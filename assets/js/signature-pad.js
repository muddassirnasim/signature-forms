/*! E-Signature Form Builder – Signature Pad. Pointer-events based, pressure/velocity aware, HiDPI, resize-safe. */
(function (global) {
	'use strict';

	function SignaturePad(canvas, opts) {
		this.canvas = canvas;
		this.opts = Object.assign({ color: '#111111', minWidth: 0.9, maxWidth: 3.2, onChange: function () {} }, opts || {});
		this.strokes = [];
		this.current = null;
		this._bind();
		this.resize();
	}

	SignaturePad.prototype._bind = function () {
		var self = this, c = this.canvas;
		c.style.touchAction = 'none';
		c.addEventListener('pointerdown', function (e) {
			if (e.button !== undefined && e.button > 0) return;
			e.preventDefault();
			try { c.setPointerCapture(e.pointerId); } catch (err) {}
			self.current = { points: [] };
			self.strokes.push(self.current);
			self._add(e);
			self._draw();
		});
		c.addEventListener('pointermove', function (e) {
			if (!self.current) return;
			e.preventDefault();
			var evts = e.getCoalescedEvents ? e.getCoalescedEvents() : [];
			if (!evts || !evts.length) evts = [e];
			for (var i = 0; i < evts.length; i++) self._add(evts[i]);
			self._draw();
		});
		var end = function () {
			if (!self.current) return;
			self.current = null;
			self.opts.onChange(self);
		};
		c.addEventListener('pointerup', end);
		c.addEventListener('pointercancel', end);
		c.addEventListener('lostpointercapture', end);

		var t;
		if (global.ResizeObserver) {
			new ResizeObserver(function () { clearTimeout(t); t = setTimeout(function () { self.resize(); }, 60); }).observe(c);
		} else {
			global.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(function () { self.resize(); }, 100); });
		}
	};

	SignaturePad.prototype._add = function (e) {
		var r = this.canvas.getBoundingClientRect();
		var p = { x: e.clientX - r.left, y: e.clientY - r.top, t: e.timeStamp || Date.now() };
		var pts = this.current.points, last = pts[pts.length - 1];
		if (last && Math.abs(last.x - p.x) < 0.5 && Math.abs(last.y - p.y) < 0.5) return;
		// Width from velocity (and pen pressure if available).
		var w = this.opts.maxWidth;
		if (last) {
			var dt = Math.max(1, p.t - last.t), v = Math.hypot(p.x - last.x, p.y - last.y) / dt;
			w = Math.max(this.opts.minWidth, this.opts.maxWidth - v * 1.4);
			w = last.w * 0.6 + w * 0.4;
		}
		if (e.pointerType === 'pen' && e.pressure > 0) w = w * (0.5 + e.pressure);
		p.w = w;
		pts.push(p);
	};

	SignaturePad.prototype.resize = function () {
		var c = this.canvas, dpr = Math.max(global.devicePixelRatio || 1, 1);
		var w = c.clientWidth, h = c.clientHeight;
		if (!w || !h) return;
		this.w = w; this.h = h;
		c.width = Math.round(w * dpr);
		c.height = Math.round(h * dpr);
		this.ctx = c.getContext('2d');
		this.ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
		this._draw();
	};

	SignaturePad.prototype._renderStroke = function (ctx, s, sx, sy, scale) {
		var pts = s.points;
		ctx.fillStyle = ctx.strokeStyle = this.opts.color;
		ctx.lineCap = ctx.lineJoin = 'round';
		if (pts.length === 1) {
			ctx.beginPath();
			ctx.arc((pts[0].x - sx) * scale, (pts[0].y - sy) * scale, pts[0].w * 0.6 * scale, 0, Math.PI * 2);
			ctx.fill();
			return;
		}
		for (var i = 1; i < pts.length; i++) {
			var p0 = pts[i - 1], p1 = pts[i];
			var m0 = i > 1 ? { x: (pts[i - 2].x + p0.x) / 2, y: (pts[i - 2].y + p0.y) / 2 } : p0;
			var m1 = { x: (p0.x + p1.x) / 2, y: (p0.y + p1.y) / 2 };
			ctx.beginPath();
			ctx.lineWidth = ((p0.w + p1.w) / 2) * scale;
			ctx.moveTo((m0.x - sx) * scale, (m0.y - sy) * scale);
			ctx.quadraticCurveTo((p0.x - sx) * scale, (p0.y - sy) * scale, (m1.x - sx) * scale, (m1.y - sy) * scale);
			ctx.stroke();
		}
		var l = pts[pts.length - 1], m = { x: (pts[pts.length - 2].x + l.x) / 2, y: (pts[pts.length - 2].y + l.y) / 2 };
		ctx.beginPath();
		ctx.lineWidth = l.w * scale;
		ctx.moveTo((m.x - sx) * scale, (m.y - sy) * scale);
		ctx.lineTo((l.x - sx) * scale, (l.y - sy) * scale);
		ctx.stroke();
	};

	SignaturePad.prototype._draw = function () {
		if (!this.ctx) return;
		this.ctx.clearRect(0, 0, this.w, this.h);
		for (var i = 0; i < this.strokes.length; i++) this._renderStroke(this.ctx, this.strokes[i], 0, 0, 1);
	};

	SignaturePad.prototype.isEmpty = function () {
		var n = 0;
		for (var i = 0; i < this.strokes.length; i++) n += this.strokes[i].points.length;
		return n < 2;
	};

	SignaturePad.prototype.undo = function () { this.strokes.pop(); this._draw(); this.opts.onChange(this); };
	SignaturePad.prototype.clear = function () { this.strokes = []; this._draw(); this.opts.onChange(this); };

	/** Cropped PNG on white, rendered at 2x for crisp print/email. */
	SignaturePad.prototype.toDataURL = function () {
		if (this.isEmpty()) return '';
		var minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity, i, j;
		for (i = 0; i < this.strokes.length; i++) for (j = 0; j < this.strokes[i].points.length; j++) {
			var p = this.strokes[i].points[j];
			minX = Math.min(minX, p.x - p.w); minY = Math.min(minY, p.y - p.w);
			maxX = Math.max(maxX, p.x + p.w); maxY = Math.max(maxY, p.y + p.w);
		}
		var pad = 12, scale = 2;
		minX -= pad; minY -= pad; maxX += pad; maxY += pad;
		var out = document.createElement('canvas');
		out.width = Math.ceil((maxX - minX) * scale);
		out.height = Math.ceil((maxY - minY) * scale);
		var ctx = out.getContext('2d');
		ctx.fillStyle = '#ffffff';
		ctx.fillRect(0, 0, out.width, out.height);
		for (i = 0; i < this.strokes.length; i++) this._renderStroke(ctx, this.strokes[i], minX, minY, scale);
		return out.toDataURL('image/png');
	};

	global.ESFSignaturePad = SignaturePad;
})(window);
