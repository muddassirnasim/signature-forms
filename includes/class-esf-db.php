<?php
/**
 * Database access and file-system helpers.
 *
 * @package ESF
 */

defined( 'ABSPATH' ) || exit;


/**


 * ESF DB class.
 */
class ESF_DB {

	const DB_VERSION = '1.2';

	/**
	 * Full table name, including the site prefix.
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'esf_entries';
	}

	/**
	 * Activate.
	 */
	public static function activate() {
		self::create_tables();
		self::protect_dir( self::upload_dir()['root'] );
		self::protect_dir( self::upload_dir()['dir'] );
		ESF_Forms::register_cpt();
		if ( ! get_option( 'esf_sample_created' ) ) {
			ESF_Templates::create_sample_form();
			update_option( 'esf_sample_created', 1, false );
		}
		if ( ! get_option( 'esf_settings' ) ) {
			update_option(
				'esf_settings',
				array(
					'from_name'  => get_bloginfo( 'name' ),
					'from_email' => ESF_Mailer::default_from_email(),
				),
				false
			);
		}
	}

	/**
	 * Maybe upgrade.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'esf_db_version' ) !== self::DB_VERSION ) {
			self::create_tables();
		}
	}

	/**
	 * Create tables.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		// Schema change through dbDelta(); the table name is the trusted site prefix.
		dbDelta( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- dbDelta() schema change.
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL,
			data longtext NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'unread',
			ip varchar(64) NOT NULL DEFAULT '',
			user_agent varchar(255) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			page_url varchar(255) NOT NULL DEFAULT '',
			mail_status varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY form_id (form_id),
			KEY created_at (created_at)
		) {$charset};"
		);
		// Email delivery log.
		dbDelta( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- dbDelta() schema change.
			"CREATE TABLE {$wpdb->prefix}esf_mail_log (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL DEFAULT 0,
			entry_id bigint(20) unsigned NOT NULL DEFAULT 0,
			notification varchar(190) NOT NULL DEFAULT '',
			recipients varchar(500) NOT NULL DEFAULT '',
			subject varchar(255) NOT NULL DEFAULT '',
			from_address varchar(190) NOT NULL DEFAULT '',
			status varchar(10) NOT NULL DEFAULT 'sent',
			error text NOT NULL,
			method varchar(20) NOT NULL DEFAULT 'mail',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY status (status)
		) {$charset};"
		);
		update_option( 'esf_db_version', self::DB_VERSION, false );
	}

	/**
	 * Root folder for all plugin files inside uploads.
	 */
	public static function upload_dir() {
		$up   = wp_upload_dir();
		$root = trailingslashit( $up['basedir'] ) . 'signature-forms';
		return array(
			'root' => $root,
			'dir'  => $root . '/signatures',
			'url'  => trailingslashit( $up['baseurl'] ) . 'esign-forms/signatures',
		);
	}

	/**
	 * Returns an initialised WP_Filesystem instance, or null when the server
	 * does not allow direct file writes.
	 */
	public static function fs() {
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		return $wp_filesystem ? $wp_filesystem : null;
	}

	/**
	 * Writes a file through WP_Filesystem, creating its folder when needed.
	 *
	 * @param mixed $path The $path value.
	 * @param mixed $contents The $contents value.
	 */
	public static function write_file( $path, $contents ) {
		$fs = self::fs();
		if ( ! $fs ) {
			return false;
		}
		wp_mkdir_p( dirname( $path ) );
		return (bool) $fs->put_contents( $path, $contents, FS_CHMOD_FILE );
	}

	/**
	 * Adds an index file and an .htaccess rule to a folder so it cannot be listed
	 * and scripts cannot run from it. $deny_all also blocks direct downloads.
	 *
	 * @param mixed $dir The $dir value.
	 * @param bool  $deny_all Block direct downloads as well as script execution.
	 */
	public static function protect_dir( $dir, $deny_all = false ) {
		wp_mkdir_p( $dir );
		if ( ! file_exists( $dir . '/index.php' ) ) {
			self::write_file( $dir . '/index.php', "<?php // Silence is golden.\n" );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			$rule = $deny_all
				? "Require all denied\n"
				: "Options -Indexes\n<FilesMatch \"\\.(php|phtml|php\\d|phar|cgi|pl|py|sh|html?|svg|js)$\">\nRequire all denied\n</FilesMatch>\n";
			self::write_file( $dir . '/.htaccess', $rule );
		}
	}

	/**
	 * Kept for backwards compatibility with earlier versions.
	 */
	public static function protect_upload_dir() {
		self::protect_dir( self::upload_dir()['root'] );
		self::protect_dir( self::upload_dir()['dir'] );
	}

	/**
	 * Insert entry.
	 *
	 * @param mixed $form_id The $form_id value.

	 * @param mixed $data The $data value.

	 * @param mixed $meta The $meta value.
	 */
	public static function insert_entry( $form_id, $data, $meta = array() ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table, prepared by $wpdb->insert().
			self::table(),
			array(
				'form_id'    => (int) $form_id,
				'data'       => wp_json_encode( $data ),
				'status'     => 'unread',
				'ip'         => isset( $meta['ip'] ) ? $meta['ip'] : '',
				'user_agent' => isset( $meta['ua'] ) ? substr( $meta['ua'], 0, 250 ) : '',
				'user_id'    => get_current_user_id(),
				'page_url'   => isset( $meta['page_url'] ) ? substr( $meta['page_url'], 0, 250 ) : '',
				'created_at' => current_time( 'mysql' ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Update entry.
	 *
	 * @param mixed $id The $id value.

	 * @param mixed $fields The $fields value.
	 */
	public static function update_entry( $id, $fields ) {
		global $wpdb;
		return $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, prepared by $wpdb->update().
			self::table(),
			$fields,
			array( 'id' => (int) $id )
		);
	}

	/**
	 * Get entry.
	 *
	 * @param mixed $id The $id value.
	 */
	public static function get_entry( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- live entry data, never cached.
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), (int) $id )
		);
		if ( $row ) {
			$row->data = json_decode( $row->data, true );
		}
		return $row;
	}

	/**
	 * Deletes an entry and its uploaded files.
	 *
	 * @param mixed $id The $id value.
	 */
	public static function delete_entry( $id ) {
		global $wpdb;
		$entry = self::get_entry( $id );
		if ( $entry && is_array( $entry->data ) ) {
			$base = trailingslashit( wp_upload_dir()['basedir'] );
			foreach ( $entry->data as $item ) {
				if ( ! isset( $item['type'] ) ) {
					continue;
				}
				if ( 'upload' === $item['type'] && ! empty( $item['files'] ) ) {
					foreach ( (array) $item['files'] as $rel ) {
						$path = realpath( $base . ltrim( str_replace( '..', '', $rel ), '/' ) );
						$root = realpath( $base . 'esign-forms/files' );
						if ( $path && $root && 0 === strpos( $path, trailingslashit( $root ) ) && 0 === strpos( $rel, 'esign-forms/files/' ) ) {
							wp_delete_file( $path );
						}
					}
				}
				if ( 'signature' === $item['type'] && ! empty( $item['file'] ) ) {
					$path = self::upload_dir()['dir'] . '/' . basename( $item['file'] );
					if ( file_exists( $path ) ) {
						wp_delete_file( $path );
					}
				}
			}
		}
		return $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, prepared by $wpdb->delete().
			self::table(),
			array( 'id' => (int) $id )
		);
	}

	/**
	 * Number of entries, optionally filtered by form and status.
	 *
	 * @param mixed $form_id The $form_id value.
	 * @param mixed $status The $status value.
	 */
	public static function count_entries( $form_id = 0, $status = '' ) {
		global $wpdb;
		$form_id = (int) $form_id;
		$table   = self::table();
		// Live counts, so results are never cached.
		if ( $form_id && '' !== $status ) {
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d AND status = %s', $table, $form_id, $status ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- live count.
		}
		if ( $form_id ) {
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d', $table, $form_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- live count.
		}
		if ( '' !== $status ) {
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', $table, $status ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- live count.
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- live count.
	}

	/**
	 * Paged entry query.
	 *
	 * @param array $args form_id, per_page (0 = all), page, search, ids.
	 * @return array{rows: array, total: int}
	 */
	public static function query_entries( $args = array() ) {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'form_id'  => 0,
				'per_page' => 20,
				'page'     => 1,
				'search'   => '',
				'ids'      => array(),
			)
		);

		$clauses = array( '1=1' );
		$params  = array( self::table() );
		if ( $args['form_id'] ) {
			$clauses[] = 'form_id = %d';
			$params[]  = (int) $args['form_id'];
		}
		if ( '' !== (string) $args['search'] ) {
			$clauses[] = 'data LIKE %s';
			$params[]  = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
		}
		if ( $args['ids'] ) {
			$ids       = array_map( 'absint', (array) $args['ids'] );
			$clauses[] = 'id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
			$params    = array_merge( $params, $ids );
		}
		$where = implode( ' AND ', $clauses );

		// Only fixed SQL fragments with placeholders are joined here; every value goes through prepare().
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ' . $where, $params ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- placeholders built from fixed fragments.

		$row_params = $params;
		$limit      = '';
		if ( (int) $args['per_page'] > 0 ) {
			$per        = (int) $args['per_page'];
			$offset     = ( max( 1, (int) $args['page'] ) - 1 ) * $per;
			$limit      = ' LIMIT %d OFFSET %d';
			$row_params = array_merge( $params, array( $per, $offset ) );
		}
		// Only fixed SQL fragments with placeholders are joined here; every value goes through prepare().
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ' . $where . ' ORDER BY id DESC' . $limit, $row_params ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- placeholders built from fixed fragments.

		foreach ( $rows as $r ) {
			$r->data = json_decode( $r->data, true );
		}
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/** Name of the email log table. */
	public static function mail_table() {
		global $wpdb;
		return $wpdb->prefix . 'esf_mail_log';
	}

	/**
	 * Records one send attempt and removes entries older than 90 days.
	 *
	 * @param array $row Keys: form_id, entry_id, notification, recipients, subject, from_address, ok, error, method.
	 */
	public static function log_mail( $row ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
			self::mail_table(),
			array(
				'form_id'      => (int) $row['form_id'],
				'entry_id'     => (int) $row['entry_id'],
				'notification' => substr( (string) $row['notification'], 0, 190 ),
				'recipients'   => substr( (string) $row['recipients'], 0, 500 ),
				'subject'      => substr( (string) $row['subject'], 0, 255 ),
				'from_address' => substr( (string) $row['from_address'], 0, 190 ),
				'status'       => $row['ok'] ? 'sent' : 'failed',
				'error'        => (string) $row['error'],
				'method'       => (string) $row['method'],
				'created_at'   => current_time( 'mysql' ),
			)
		);
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- housekeeping on a custom table.
			$wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::mail_table(), gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) )
		);
	}

	/**
	 * Paged send log.
	 *
	 * @param string $status 'all' or 'failed'.
	 * @param int    $page   Page number.
	 * @param int    $per    Rows per page.
	 * @return array{rows: array, total: int}
	 */
	public static function query_mail_log( $status = 'all', $page = 1, $per = 25 ) {
		global $wpdb;
		$table  = self::mail_table();
		$offset = ( max( 1, (int) $page ) - 1 ) * (int) $per;
		if ( 'failed' === $status ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', $table, 'failed' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- live log.
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY id DESC LIMIT %d OFFSET %d', $table, 'failed', (int) $per, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- live log.
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- live log.
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, (int) $per, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- live log.
		}
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Counts sent and failed emails since a time.
	 *
	 * @param int $days Number of days to look back.
	 * @return array{sent: int, failed: int}
	 */
	public static function mail_counts( $days = 7 ) {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - (int) $days * DAY_IN_SECONDS );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i WHERE created_at >= %s GROUP BY status', self::mail_table(), $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- live log.
		$out   = array(
			'sent'   => 0,
			'failed' => 0,
		);
		foreach ( (array) $rows as $r ) {
			$out[ $r->status ] = (int) $r->n;
		}
		return $out;
	}
}
