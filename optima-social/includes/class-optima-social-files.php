<?php
/**
 * Pictures and files: the art that comes in with a post, and what a firm adds
 * to a request or a change.
 *
 * Files live in one folder under uploads, each under a long random name with
 * no trace of the firm or the original file name, and never in the media
 * library. Nothing links to the folder. A file is only ever shown through a
 * signed address that stops working after a few hours.
 *
 * A firm can add pictures, PDFs and Word files up to the size set on the
 * Social screen. Files are removed a set number of days after their post goes
 * out; the approval record stays.
 *
 * @package Optima_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Optima_Social_Files {

	const FOLDER = 'optima-social';
	const LIFE   = 6 * 3600;

	/** What a firm may add: extension => type. */
	const TYPES = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'gif'  => 'image/gif',
		'webp' => 'image/webp',
		'heic' => 'image/heic',
		'pdf'  => 'application/pdf',
		'doc'  => 'application/msword',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
	);

	/** The folder, made on first use with a closed door for servers that honor it. */
	public static function dir(): string {
		$up  = wp_upload_dir( null, false );
		$dir = trailingslashit( $up['basedir'] ) . self::FOLDER;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			// phpcs:disable WordPress.WP.AlternativeFunctions -- two tiny guard files in the plugin's own folder.
			@file_put_contents( $dir . '/index.html', '' );
			@file_put_contents( $dir . '/.htaccess', "Require all denied\n" );
			// phpcs:enable
		}
		return $dir;
	}

	private static function path( array $file ): string {
		$name = (string) ( $file['file'] ?? '' );
		return preg_match( '/^[a-f0-9]{40}\.[a-z0-9]{2,5}$/', $name ) ? self::dir() . '/' . $name : '';
	}

	/** The type for a file name, or '' when it is not one a firm may add. */
	private static function type_for( string $name ): string {
		$ext = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
		return self::TYPES[ $ext ] ?? '';
	}

	/** Does the file's own content match what its name says it is? */
	private static function real( string $path, string $ext ): bool {
		$head = (string) file_get_contents( $path, false, null, 0, 16 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reads the first bytes of a local file.
		switch ( $ext ) {
			case 'jpg':
			case 'jpeg':
				return 0 === strpos( $head, "\xFF\xD8\xFF" );
			case 'png':
				return 0 === strpos( $head, "\x89PNG" );
			case 'gif':
				return 0 === strpos( $head, 'GIF8' );
			case 'webp':
				return 0 === strpos( $head, 'RIFF' ) && 'WEBP' === substr( $head, 8, 4 );
			case 'heic':
				return 'ftyp' === substr( $head, 4, 4 );
			case 'pdf':
				return 0 === strpos( $head, '%PDF' );
			case 'docx':
				return 0 === strpos( $head, "PK\x03\x04" );
			case 'doc':
				return 0 === strpos( $head, "\xD0\xCF\x11\xE0" );
		}
		return false;
	}

	/**
	 * Keep a file that is already on disk (an upload's temporary file or bytes just written).
	 *
	 * @return array|string The file record, or why not: type, size, save.
	 */
	private static function keep( string $from, string $name, bool $uploaded ) {
		$type = self::type_for( $name );
		$ext  = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( '' === $type || ! is_readable( $from ) || ! self::real( $from, $ext ) ) {
			return 'type';
		}
		$size = (int) filesize( $from );
		if ( $size < 1 || $size > (int) Optima_Social::get( 'max_mb' ) * MB_IN_BYTES ) {
			return 'size';
		}
		$file = bin2hex( random_bytes( 20 ) ) . '.' . ( 'jpeg' === $ext ? 'jpg' : $ext );
		$to   = self::dir() . '/' . $file;
		$done = $uploaded ? move_uploaded_file( $from, $to ) : rename( $from, $to ); // phpcs:ignore Generic.PHP.ForbiddenFunctions, WordPress.WP.AlternativeFunctions -- into the plugin's own folder, under a random name.
		if ( ! $done ) {
			return 'save';
		}
		$record = array(
			'file' => $file,
			'name' => sanitize_file_name( $name ),
			'type' => $type,
			'size' => $size,
			'sum'  => (string) hash_file( 'sha256', $to ),
			'at'   => time(),
		);
		if ( 0 === strpos( $type, 'image/' ) && 'image/heic' !== $type ) {
			$dims = @getimagesize( $to ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a picture that cannot be measured is still kept.
			if ( $dims ) {
				$record['w'] = (int) $dims[0];
				$record['h'] = (int) $dims[1];
			}
		}
		return $record;
	}

	/**
	 * Keep the files a person added to a form.
	 *
	 * @param array $field One $_FILES entry, single or multiple.
	 * @return array array( records, problems ). Problems: file name => type, size or save.
	 */
	public static function uploads( array $field, int $max = 6 ): array {
		$names = (array) ( $field['name'] ?? array() );
		$tmps  = (array) ( $field['tmp_name'] ?? array() );
		$errs  = (array) ( $field['error'] ?? array() );
		$kept  = array();
		$bad   = array();
		foreach ( $names as $i => $name ) {
			$name = sanitize_file_name( (string) $name );
			if ( '' === $name || UPLOAD_ERR_NO_FILE === (int) ( $errs[ $i ] ?? 0 ) ) {
				continue;
			}
			if ( count( $kept ) >= $max ) {
				$bad[ $name ] = 'many';
				continue;
			}
			if ( UPLOAD_ERR_OK !== (int) ( $errs[ $i ] ?? 0 ) || ! is_uploaded_file( (string) ( $tmps[ $i ] ?? '' ) ) ) {
				$bad[ $name ] = in_array( (int) ( $errs[ $i ] ?? 0 ), array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ? 'size' : 'save';
				continue;
			}
			$record = self::keep( (string) $tmps[ $i ], $name, true );
			if ( is_array( $record ) ) {
				$kept[] = $record;
			} else {
				$bad[ $name ] = $record;
			}
		}
		return array( $kept, $bad );
	}

	/**
	 * Keep bytes that came in with a post (the routine sent them, or they were fetched).
	 *
	 * @return array|string The file record, or why not.
	 */
	public static function bytes( string $bytes, string $name ) {
		$tmp = wp_tempnam( 'optima-social' );
		if ( ! $tmp || false === file_put_contents( $tmp, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- a temporary file.
			return 'save';
		}
		$record = self::keep( $tmp, $name, false );
		if ( ! is_array( $record ) && file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}
		return $record;
	}

	/**
	 * Fetch a picture from an https address and keep it.
	 *
	 * @return array|string The file record, or why not.
	 */
	public static function fetch( string $url, string $name = '' ) {
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return 'type';
		}
		$got = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 20,
				'redirection'         => 2,
				'limit_response_size' => (int) Optima_Social::get( 'max_mb' ) * MB_IN_BYTES + 1,
			)
		);
		if ( is_wp_error( $got ) || 200 !== (int) wp_remote_retrieve_response_code( $got ) ) {
			return 'save';
		}
		if ( '' === $name || '' === self::type_for( $name ) ) {
			$name = (string) wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		}
		if ( '' === self::type_for( $name ) ) {
			$ext  = array_search( strtolower( trim( (string) strtok( (string) wp_remote_retrieve_header( $got, 'content-type' ), ';' ) ) ), self::TYPES, true );
			$name = 'picture.' . ( $ext ? $ext : 'bin' );
		}
		return self::bytes( (string) wp_remote_retrieve_body( $got ), $name );
	}

	public static function remove( $file ): void {
		$path = is_array( $file ) ? self::path( $file ) : '';
		if ( '' !== $path && file_exists( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/* ---- Showing a file ----------------------------------------------- */

	private static function sig( string $file, int $until ): string {
		return substr( Optima_Social_Access::keyed( 'file', $file . ':' . $until, Optima_Social::salt() ), 0, 32 );
	}

	/** A signed address for a file, good for a few hours. '' when the file is gone. */
	public static function url( array $file ): string {
		if ( '' === self::path( $file ) || ! empty( $file['gone'] ) ) {
			return '';
		}
		// Rounded up to the hour so a page reloaded in the same hour reuses the browser's copy.
		$until = (int) ( ceil( ( time() + self::LIFE ) / 3600 ) * 3600 );
		return add_query_arg(
			array(
				'f' => $file['file'],
				'e' => $until,
				's' => self::sig( $file['file'], $until ),
			),
			rest_url( 'optima-social/v1/file' )
		);
	}

	/** Send a file for a signed address, then stop. Called by the REST route. */
	public static function serve( string $file, int $until, string $sig ): void {
		$path = self::path( array( 'file' => $file ) );
		if ( '' === $path || $until < time() || ! hash_equals( self::sig( $file, $until ), $sig ) || ! is_readable( $path ) ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}
		$type = self::type_for( $file );
		header( 'Content-Type: ' . ( '' !== $type ? $type : 'application/octet-stream' ) );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'Content-Disposition: ' . ( 0 === strpos( $type, 'image/' ) ? 'inline' : 'attachment' ) . '; filename="file.' . pathinfo( $file, PATHINFO_EXTENSION ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'Cache-Control: private, max-age=3600' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- streams a local file to the browser.
		exit;
	}

	/* ---- Clearing out ------------------------------------------------- */

	/**
	 * Remove files whose time is up: a post's art and change files a set number
	 * of days after it went out (or after the firm said not to post it), and a
	 * request's files the same number of days after its post went out or the
	 * request was closed. The records stay, marked as removed.
	 */
	public static function sweep(): void {
		$days   = (int) Optima_Social::get( 'file_days' );
		$before = time() - $days * DAY_IN_SECONDS;
		foreach ( Optima_Social_Store::firms() as $firm ) {
			if ( $firm['sample'] ) {
				continue;
			}
			$out = array();
			foreach ( Optima_Social_Store::posts( $firm['id'] ) as $post ) {
				$when = 'posted' === $post['state'] ? (int) strtotime( $post['posted'] . ' 00:00:00' ) : ( 'declined' === $post['state'] ? $post['changed'] : 0 );
				if ( 'posted' === $post['state'] ) {
					$out[ $post['id'] ] = $when;
				}
				if ( ! $when || $when > $before ) {
					continue;
				}
				$set = array();
				foreach ( array( 'media', 'files' ) as $key ) {
					$list = self::clear( $post[ $key ] );
					if ( null !== $list ) {
						$set[ $key ] = $list;
					}
				}
				if ( $set ) {
					Optima_Social_Store::post_set( $post['id'], $set );
				}
			}
			foreach ( Optima_Social_Store::requests( $firm['id'] ) as $request ) {
				$when = $request['post'] ? (int) ( $out[ $request['post'] ] ?? 0 ) : ( 'closed' === $request['state'] ? $request['changed'] : 0 );
				if ( ! $when || $when > $before ) {
					continue;
				}
				$list = self::clear( $request['files'] );
				if ( null !== $list ) {
					Optima_Social_Store::request_set( $request['id'], array( 'files' => $list ) );
				}
			}
		}
	}

	/** Remove every file in a list that is still there. Null when nothing needed removing. */
	private static function clear( array $files ): ?array {
		$did = false;
		foreach ( $files as $i => $file ) {
			if ( empty( $file['gone'] ) ) {
				self::remove( $file );
				$files[ $i ]['gone'] = time();
				$did                 = true;
			}
		}
		return $did ? $files : null;
	}
}
