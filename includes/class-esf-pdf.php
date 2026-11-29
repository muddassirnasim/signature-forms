<?php
/**
 * Creates PDF copies of submissions (no external library).
 *
 * @package ESF
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds a clean A4 PDF: logo, title band, sections, signature and page footers.
 */
class ESF_PDF {

	const W = 595.28;
	const H = 841.89;
	const M = 48;

	/**
	 * String> Finished page content streams.
	 *
	 * @var array<int,
	 */
	private $pages = array();

	/**
	 * Content stream of the page being built.
	 *
	 * @var string
	 */
	private $cur = '';

	/**
	 * Current vertical position on the page.
	 *
	 * @var float
	 */
	private $y = 0;

	/**
	 * Array> Embedded JPEG images.
	 *
	 * @var array<int,
	 */
	private $images = array();

	/**
	 * Float> Accent colour as RGB fractions.
	 *
	 * @var array<int,
	 */
	private $accent = array( 0.12, 0.44, 0.36 );

	/**
	 * Float> Body text colour.
	 *
	 * @var array<int,
	 */
	private $ink = array( 0.11, 0.14, 0.16 );

	/**
	 * Float> Secondary text colour.
	 *
	 * @var array<int,
	 */
	private $muted = array( 0.42, 0.46, 0.50 );

	/**
	 * Float> Divider colour.
	 *
	 * @var array<int,
	 */
	private $rule = array( 0.89, 0.91, 0.93 );

	/**
	 * Float> Background for alternate rows.
	 *
	 * @var array<int,
	 */
	private $zebra = array( 0.975, 0.98, 0.985 );

	/**
	 * Helvetica glyph widths (1/1000 em) for ASCII 32 to 126.
	 *
	 * @var int[]
	 */
	private static $w = array( 278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584 );

	/**
	 * Writes the PDF to the protected uploads folder.
	 *
	 * @param int   $form_id  Form ID.
	 * @param int   $entry_id Entry ID.
	 * @param array $data     Submission data.
	 * @param array $settings Form settings.
	 * @param array $meta     Optional ip and date.
	 * @return string Absolute path, or '' on failure.
	 */
	public static function create_file( $form_id, $entry_id, $data, $settings, $meta = array() ) {
		$bin = self::render( $form_id, $entry_id, $data, $settings, $meta );
		if ( ! $bin ) {
			return '';
		}
		$dir = ESF_DB::upload_dir()['root'] . '/pdf';
		ESF_DB::protect_dir( $dir, true );
		$title = sanitize_file_name( strtolower( get_the_title( $form_id ) ) );
		$path  = $dir . '/' . ( $title ? $title : 'form' ) . '-' . ( $entry_id ? $entry_id : 'x' ) . '-' . wp_generate_password( 8, false, false ) . '.pdf';
		return ESF_DB::write_file( $path, $bin ) ? $path : '';
	}

	/**
	 * Renders a submission to PDF bytes.
	 *
	 * @param int   $form_id  Form ID.
	 * @param int   $entry_id Entry ID.
	 * @param array $data     Submission data.
	 * @param array $settings Form settings.
	 * @param array $meta     Optional ip and date.
	 * @return string PDF file contents.
	 */
	public static function render( $form_id, $entry_id, $data, $settings, $meta = array() ) {
		$pdf = new self();
		if ( ! empty( $settings['accent_color'] ) && preg_match( '/^#([0-9a-f]{6})$/i', $settings['accent_color'], $m ) ) {
			$pdf->accent = array(
				hexdec( substr( $m[1], 0, 2 ) ) / 255,
				hexdec( substr( $m[1], 2, 2 ) ) / 255,
				hexdec( substr( $m[1], 4, 2 ) ) / 255,
			);
		}
		$title = ESF_Mailer::replace_tags( ! empty( $settings['pdf_title'] ) ? $settings['pdf_title'] : '{form_name}', $form_id, $entry_id, $data, false );
		return $pdf->build( $title, $entry_id, $data, $meta );
	}

	/**
	 * Encodes text for the PDF's WinAnsi font.
	 *
	 * @param mixed $s The $s value.
	 */
	private static function enc( $s ) {
		$s = html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES, 'UTF-8' );
		$s = strtr(
			$s,
			array(
				'’'  => "'",
				'‘'  => "'",
				'“'  => '"',
				'”'  => '"',
				'–'  => '-',
				'—'  => '-',
				'…'  => '...',
				"\t" => ' ',
			)
		);
		$c = iconv( 'UTF-8', 'Windows-1252//TRANSLIT', $s );
		if ( false !== $c ) {
			return $c;
		}
		return preg_replace( '/[^\x20-\x7E\n]/', '?', $s );
	}

	/**
	 * Escapes PDF string delimiters.
	 *
	 * @param mixed $s The $s value.
	 */
	private static function esc( $s ) {
		return str_replace( array( '\\', '(', ')', "\r" ), array( '\\\\', '\\(', '\\)', '' ), $s );
	}

	/**
	 * Measures a string in PDF units.
	 *
	 * @param mixed $s The $s value.
	 * @param mixed $size The $size value.
	 * @param mixed $bold The $bold value.
	 */
	private function width( $s, $size, $bold = false ) {
		$w = 0;
		$l = strlen( $s );
		for ( $i = 0; $i < $l; $i++ ) {
			$o  = ord( $s[ $i ] );
			$w += ( $o >= 32 && $o <= 126 ) ? self::$w[ $o - 32 ] : 556;
		}
		return $w * $size / 1000 * ( $bold ? 1.06 : 1 );
	}

	/**
	 * Wraps text to a maximum width, breaking very long words.
	 *
	 * @param mixed $text The $text value.
	 * @param mixed $size The $size value.
	 * @param mixed $max The $max value.
	 * @param mixed $bold The $bold value.
	 */
	private function wrap( $text, $size, $max, $bold = false ) {
		$out = array();
		foreach ( explode( "\n", $text ) as $para ) {
			$line = '';
			foreach ( preg_split( '/ +/', $para ) as $word ) {
				$try = '' === $line ? $word : $line . ' ' . $word;
				if ( $this->width( $try, $size, $bold ) <= $max ) {
					$line = $try;
					continue;
				}
				if ( '' !== $line ) {
					$out[] = $line;
				}
				$word_len = strlen( $word );
				while ( $this->width( $word, $size, $bold ) > $max && $word_len > 1 ) {
					$n = strlen( $word );
					while ( $n > 1 && $this->width( substr( $word, 0, $n ), $size, $bold ) > $max ) {
						--$n;
					}
					$out[]    = substr( $word, 0, $n );
					$word     = substr( $word, $n );
					$word_len = strlen( $word );
				}
				$line = $word;
			}
			$out[] = $line;
		}
		return $out;
	}

	/**
	 * Starts a new page.
	 */
	private function new_page() {
		if ( '' !== $this->cur ) {
			$this->pages[] = $this->cur;
		}
		$this->cur = '';
		$this->y   = self::H - self::M - 6;
	}

	/**
	 * Starts a new page if $h will not fit.
	 *
	 * @param mixed $h The $h value.
	 */
	private function ensure( $h ) {
		if ( $this->y - $h < self::M + 30 ) {
			$this->new_page();
		}
	}

	/**
	 * Draws text at a position.
	 *
	 * @param mixed $x The $x value.
	 * @param mixed $y The $y value.
	 * @param mixed $s The $s value.
	 * @param mixed $size The $size value.
	 * @param mixed $bold The $bold value.
	 * @param mixed $rgb The $rgb value.
	 */
	private function text( $x, $y, $s, $size, $bold = false, $rgb = null ) {
		$rgb        = null === $rgb ? $this->ink : $rgb;
		$this->cur .= sprintf( "BT /%s %.2F Tf %.3F %.3F %.3F rg %.2F %.2F Td (%s) Tj ET\n", $bold ? 'F2' : 'F1', $size, $rgb[0], $rgb[1], $rgb[2], $x, $y, self::esc( $s ) );
	}

	/**
	 * Draws text right-aligned to $right.
	 *
	 * @param mixed $right The $right value.
	 * @param mixed $y The $y value.
	 * @param mixed $s The $s value.
	 * @param mixed $size The $size value.
	 * @param mixed $bold The $bold value.
	 * @param mixed $rgb The $rgb value.
	 */
	private function text_right( $right, $y, $s, $size, $bold = false, $rgb = null ) {
		$this->text( $right - $this->width( $s, $size, $bold ), $y, $s, $size, $bold, $rgb );
	}

	/**
	 * Fills a rectangle.
	 *
	 * @param mixed $x The $x value.
	 * @param mixed $y The $y value.
	 * @param mixed $w The $w value.
	 * @param mixed $h The $h value.
	 * @param mixed $rgb The $rgb value.
	 */
	private function rect( $x, $y, $w, $h, $rgb ) {
		$this->cur .= sprintf( "%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n", $rgb[0], $rgb[1], $rgb[2], $x, $y, $w, $h );
	}

	/**
	 * Strokes a rectangle outline.
	 *
	 * @param mixed $x The $x value.
	 * @param mixed $y The $y value.
	 * @param mixed $w The $w value.
	 * @param mixed $h The $h value.
	 * @param mixed $rgb The $rgb value.
	 */
	private function frame( $x, $y, $w, $h, $rgb ) {
		$this->cur .= sprintf( "%.3F %.3F %.3F RG 0.8 w %.2F %.2F %.2F %.2F re S\n", $rgb[0], $rgb[1], $rgb[2], $x, $y, $w, $h );
	}

	/**
	 * Draws a horizontal line.
	 *
	 * @param mixed $x1 The $x1 value.
	 * @param mixed $x2 The $x2 value.
	 * @param mixed $y The $y value.
	 * @param mixed $rgb The $rgb value.
	 * @param mixed $width The $width value.
	 */
	private function line( $x1, $x2, $y, $rgb = null, $width = 0.6 ) {
		$rgb        = null === $rgb ? $this->rule : $rgb;
		$this->cur .= sprintf( "%.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S\n", $rgb[0], $rgb[1], $rgb[2], $width, $x1, $y, $x2, $y );
	}

	/**
	 * Loads a PNG or JPEG file and stores it as a JPEG image.
	 *
	 * @param string $path Absolute file path.
	 * @return int Image index, or -1 when it cannot be used.
	 */
	private function add_image( $path ) {
		if ( ! $path || ! file_exists( $path ) || ! function_exists( 'imagecreatefromstring' ) ) {
			return -1;
		}
		$fs  = ESF_DB::fs();
		$raw = $fs ? $fs->get_contents( $path ) : false;
		if ( ! $raw ) {
			return -1;
		}
		$src = imagecreatefromstring( $raw );
		if ( ! $src ) {
			return -1;
		}
		$w   = imagesx( $src );
		$h   = imagesy( $src );
		$dst = imagecreatetruecolor( $w, $h );
		imagefill( $dst, 0, 0, imagecolorallocate( $dst, 255, 255, 255 ) );
		imagecopy( $dst, $src, 0, 0, 0, 0, $w, $h );
		ob_start();
		imagejpeg( $dst, null, 90 );
		$jpg = ob_get_clean();
		imagedestroy( $src );
		imagedestroy( $dst );
		$this->images[] = array(
			'w'    => $w,
			'h'    => $h,
			'data' => $jpg,
		);
		return count( $this->images ) - 1;
	}

	/**
	 * Returns the header logo image index (site logo), or -1.
	 */
	private function logo() {
		return $this->add_image( ESF_Mailer::site_logo_path() );
	}

	/**
	 * Builds the whole document.
	 *
	 * @param mixed $title The $title value.
	 * @param mixed $entry_id The $entry_id value.
	 * @param mixed $data The $data value.
	 * @param mixed $meta The $meta value.
	 */
	private function build( $title, $entry_id, $data, $meta ) {
		$this->new_page();
		$cw   = self::W - 2 * self::M;
		$lw   = 150;
		$vx   = self::M + $lw + 16;
		$vw   = $cw - $lw - 16;
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$when = isset( $meta['date'] ) ? $meta['date'] : wp_date( 'd M Y, H:i' );

		// Accent bar and header.
		$this->rect( 0, self::H - 10, self::W, 10, $this->accent );
		$top = self::H - 44;
		$img = $this->logo();
		if ( $img >= 0 ) {
			$im = $this->images[ $img ];
			$dh = 34;
			$dw = min( 150, $dh * $im['w'] / max( 1, $im['h'] ) );
			$dh = $dw * $im['h'] / max( 1, $im['w'] );
			if ( $dh > 40 ) {
				$dh = 40;
				$dw = $dh * $im['w'] / max( 1, $im['h'] );
			}
			$this->cur .= sprintf( "q %.2F 0 0 %.2F %.2F %.2F cm /Im%d Do Q\n", $dw, $dh, self::M, $top - $dh, $img );
		} else {
			$this->text( self::M, $top - 16, self::enc( $site ), 15, true, $this->accent );
		}
		$this->text_right( self::W - self::M, $top - 4, self::enc( $title ), 17, true );
		$ref = self::enc( __( 'Entry', 'e-signature-form-builder' ) . ' #' . $entry_id . '   |   ' . $when );
		$this->text_right( self::W - self::M, $top - 20, $ref, 9, false, $this->muted );
		$this->y = $top - 52;
		$this->line( self::M, self::W - self::M, $this->y, $this->rule, 0.8 );
		$this->y -= 22;

		$section = '';
		foreach ( $data as $d ) {
			if ( 'hidden' === $d['type'] ) {
				continue;
			}
			if ( ! empty( $d['section'] ) && $d['section'] !== $section ) {
				$section = $d['section'];
				$this->ensure( 48 );
				$this->y -= 10;
				$this->text( self::M, $this->y - 9, strtoupper( self::enc( $section ) ), 8.5, true, $this->accent );
				$this->y -= 14;
				$this->line( self::M, self::W - self::M, $this->y, $this->accent, 0.9 );
				$this->y -= 6;
			}

			$label = $this->wrap( self::enc( $d['label'] ), 9, $lw, true );

			if ( 'signature' === $d['type'] ) {
				$this->signature_row( $d, $label, $vx, $vw, $cw );
				continue;
			}

			if ( 'upload' === $d['type'] ) {
				$value = '' === $d['value'] ? '-' : implode(
					"\n",
					array_map(
						function ( $u ) {
							return preg_replace( '/^[A-Za-z0-9]{12}-/', '', basename( $u ) );
						},
						array_filter( explode( "\n", $d['value'] ) )
					)
				);
			} else {
				$value = '' === $d['value'] ? '-' : $d['value'];
			}
			$vals = $this->wrap( self::enc( $value ), 10, $vw );
			$rows = max( count( $label ), count( $vals ) );
			$h    = $rows * 13.5 + 12;
			$this->ensure( $h );
			$top_row = $this->y;
			$this->rect( self::M, $top_row - $h, $cw, $h, $this->zebra );
			foreach ( $label as $i => $l ) {
				$this->text( self::M + 8, $top_row - 13 - $i * 13.5, $l, 9, true, $this->muted );
			}
			foreach ( $vals as $i => $v ) {
				$this->text( $vx, $top_row - 13 - $i * 13.5, $v, 10, false, $this->ink );
			}
			$this->y = $top_row - $h;
			$this->line( self::M, self::W - self::M, $this->y );
		}

		$this->y -= 16;
		$this->ensure( 24 );
		/* translators: 1: submission date and time, 2: IP address. */
		$this->text( self::M, $this->y, self::enc( sprintf( __( 'Submitted on %1$s from IP %2$s', 'e-signature-form-builder' ), $when, isset( $meta['ip'] ) ? $meta['ip'] : '-' ) ), 8, false, $this->muted );
		$this->pages[] = $this->cur;
		return $this->output();
	}

	/**
	 * Draws the signature row: label on the left, framed image on the right.
	 *
	 * @param mixed $d The $d value.
	 * @param mixed $label The $label value.
	 * @param mixed $vx The $vx value.
	 * @param mixed $vw The $vw value.
	 * @param mixed $cw The $cw value.
	 */
	private function signature_row( $d, $label, $vx, $vw, $cw ) {
		$img   = ! empty( $d['file'] ) ? $this->add_image( ESF_DB::upload_dir()['dir'] . '/' . basename( $d['file'] ) ) : -1;
		$box_w = min( 240, $vw );
		$box_h = 96;
		$this->ensure( $box_h + 40 );
		$top = $this->y;
		$this->rect( self::M, $top - $box_h - 34, $cw, $box_h + 34, $this->zebra );
		foreach ( $label as $i => $l ) {
			$this->text( self::M + 8, $top - 13 - $i * 13.5, $l, 9, true, $this->muted );
		}
		$this->frame( $vx, $top - $box_h - 4, $box_w, $box_h, $this->rule );
		if ( $img >= 0 ) {
			$im = $this->images[ $img ];
			$dw = $box_w - 20;
			$dh = $dw * $im['h'] / max( 1, $im['w'] );
			if ( $dh > $box_h - 16 ) {
				$dh = $box_h - 16;
				$dw = $dh * $im['w'] / max( 1, $im['h'] );
			}
			$ix         = $vx + ( $box_w - $dw ) / 2;
			$iy         = $top - 4 - $box_h + ( $box_h - $dh ) / 2;
			$this->cur .= sprintf( "q %.2F 0 0 %.2F %.2F %.2F cm /Im%d Do Q\n", $dw, $dh, $ix, $iy, $img );
		} else {
			$this->text( $vx + 10, $top - 4 - $box_h / 2, '-', 10, false, $this->muted );
		}
		$method = isset( $d['parts']['method'] ) ? ucfirst( $d['parts']['method'] ) : 'Draw';
		/* translators: %s: signing method, such as Draw, Type or Upload. */
		$this->text( $vx, $top - $box_h - 20, self::enc( sprintf( __( 'Signed electronically (%s)', 'e-signature-form-builder' ), $method ) ), 7.5, false, $this->muted );
		$this->y = $top - $box_h - 34;
		$this->line( self::M, self::W - self::M, $this->y );
	}

	/**
	 * Serialises the document with footers and page numbers.
	 */
	private function output() {
		$objs    = array();
		$n       = count( $this->pages );
		$total   = $n;
		$objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
		$objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
		$objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
		$next    = 5;
		$xobj    = '';
		foreach ( $this->images as $i => $im ) {
			$objs[ $next ] = array( '<< /Type /XObject /Subtype /Image /Width ' . $im['w'] . ' /Height ' . $im['h'] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen( $im['data'] ) . ' >>', $im['data'] );
			$xobj         .= '/Im' . $i . ' ' . $next . ' 0 R ';
			++$next;
		}
		$res  = '<< /Font << /F1 3 0 R /F2 4 0 R >>' . ( $xobj ? ' /XObject << ' . $xobj . '>>' : '' ) . ' >>';
		$kids = array();
		$site = self::enc( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		foreach ( $this->pages as $i => $content ) {
			$footer              = sprintf( "%.2F %.2F %.2F RG 0.6 w %.2F %.2F m %.2F %.2F l S\n", $this->rule[0], $this->rule[1], $this->rule[2], self::M, self::M + 8, self::W - self::M, self::M + 8 );
			$footer             .= sprintf( "BT /F1 7.5 Tf %.3F %.3F %.3F rg %.2F %.2F Td (%s) Tj ET\n", $this->muted[0], $this->muted[1], $this->muted[2], self::M, self::M - 6, self::esc( $site ) );
			$pn                  = sprintf( /* translators: 1: page number, 2: total pages. */ __( 'Page %1$d of %2$d', 'e-signature-form-builder' ), $i + 1, $total );
			$footer             .= sprintf( "BT /F1 7.5 Tf %.3F %.3F %.3F rg %.2F %.2F Td (%s) Tj ET\n", $this->muted[0], $this->muted[1], $this->muted[2], self::W - self::M - $this->width( $pn, 7.5 ), self::M - 6, self::esc( $pn ) );
			$stream              = $content . $footer;
			$page_id             = $next++;
			$content_id          = $next++;
			$objs[ $page_id ]    = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::W . ' ' . self::H . '] /Resources ' . $res . ' /Contents ' . $content_id . ' 0 R >>';
			$objs[ $content_id ] = array( '<< /Length ' . strlen( $stream ) . ' >>', $stream );
			$kids[]              = $page_id . ' 0 R';
		}
		$objs[2] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . $n . ' >>';
		ksort( $objs );

		$out  = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offs = array();
		foreach ( $objs as $id => $o ) {
			$offs[ $id ] = strlen( $out );
			$out        .= $id . " 0 obj\n" . ( is_array( $o ) ? $o[0] . "\nstream\n" . $o[1] . "\nendstream" : $o ) . "\nendobj\n";
		}
		$xref = strlen( $out );
		$max  = max( array_keys( $objs ) );
		$out .= "xref\n0 " . ( $max + 1 ) . "\n0000000000 65535 f \n";
		for ( $i = 1; $i <= $max; $i++ ) {
			$out .= isset( $offs[ $i ] ) ? sprintf( "%010d 00000 n \n", $offs[ $i ] ) : "0000000000 65535 f \n";
		}
		$out .= "trailer\n<< /Size " . ( $max + 1 ) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
		return $out;
	}
}
