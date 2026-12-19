<?php
/**
 * ZIP export: ZipArchive when available, with a pure-PHP fallback writer.
 *
 * @package WPStaticForge
 */

namespace WPStaticForge;

/**
 * Creates ZIP archives of an export directory.
 */
class Zip_Exporter {

	/**
	 * Create a zip of $source_dir at $zip_path.
	 *
	 * @param string $source_dir Directory to archive.
	 * @param string $zip_path   Destination zip file.
	 * @param string $root_name  Optional top-level folder name inside the archive ('' = none).
	 * @return array { files: int, bytes: int, engine: string }
	 * @throws \RuntimeException On failure.
	 */
	public static function create( $source_dir, $zip_path, $root_name = '' ) {
		$source_dir = rtrim( $source_dir, '/\\' );
		if ( ! is_dir( $source_dir ) ) {
			throw new \RuntimeException( 'Source directory does not exist: ' . $source_dir );
		}
		$dir = dirname( $zip_path );
		if ( ! is_dir( $dir ) && ! mkdir( $dir, 0755, true ) && ! is_dir( $dir ) ) {
			throw new \RuntimeException( 'Cannot create directory for zip: ' . $dir );
		}
		if ( file_exists( $zip_path ) ) {
			unlink( $zip_path );
		}

		$files = self::list_files( $source_dir );
		$root  = '' !== $root_name ? trim( $root_name, '/' ) . '/' : '';

		if ( class_exists( '\\ZipArchive' ) ) {
			$zip = new \ZipArchive();
			if ( true !== $zip->open( $zip_path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
				throw new \RuntimeException( 'Cannot open zip for writing: ' . $zip_path );
			}
			foreach ( $files as $rel ) {
				$zip->addFile( $source_dir . '/' . $rel, $root . $rel );
			}
			if ( ! $zip->close() ) {
				throw new \RuntimeException( 'Failed to write zip: ' . $zip_path );
			}
			return array(
				'files'  => count( $files ),
				'bytes'  => (int) filesize( $zip_path ),
				'engine' => 'ZipArchive',
			);
		}

		$writer = new Zip_Writer( $zip_path );
		foreach ( $files as $rel ) {
			$writer->add_file( $source_dir . '/' . $rel, $root . $rel );
		}
		$writer->close();
		return array(
			'files'  => count( $files ),
			'bytes'  => (int) filesize( $zip_path ),
			'engine' => 'Zip_Writer',
		);
	}

	/**
	 * List files under a directory, relative paths, sorted.
	 *
	 * @param string $dir Directory.
	 * @return string[]
	 */
	public static function list_files( $dir ) {
		$files = array();
		$dir   = rtrim( $dir, '/\\' );
		$it    = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::LEAVES_ONLY
		);
		foreach ( $it as $item ) {
			if ( $item->isFile() ) {
				$files[] = str_replace( '\\', '/', substr( $item->getPathname(), strlen( $dir ) + 1 ) );
			}
		}
		sort( $files, SORT_STRING );
		return $files;
	}

	/**
	 * Read the central directory of a zip (for verification without ext-zip).
	 *
	 * @param string $zip_path Zip path.
	 * @return array[] Each: { name, crc, csize, usize, method, offset }.
	 * @throws \RuntimeException On malformed archives.
	 */
	public static function list_entries( $zip_path ) {
		$data = file_get_contents( $zip_path ); // phpcs:ignore
		if ( false === $data ) {
			throw new \RuntimeException( 'Cannot read zip.' );
		}
		$eocd = strrpos( $data, "PK\x05\x06" );
		if ( false === $eocd ) {
			throw new \RuntimeException( 'End of central directory not found.' );
		}
		$e       = unpack( 'vdisk/vcd_disk/vdisk_entries/ventries/Vcd_size/Vcd_offset/vcomment', substr( $data, $eocd + 4, 18 ) );
		$pos     = $e['cd_offset'];
		$entries = array();
		for ( $i = 0; $i < $e['entries']; $i++ ) {
			if ( "PK\x01\x02" !== substr( $data, $pos, 4 ) ) {
				throw new \RuntimeException( 'Bad central directory header.' );
			}
			$h = unpack( 'vver_made/vver/vflag/vmethod/vmtime/vmdate/Vcrc/Vcsize/Vusize/vname_len/vextra_len/vcomment_len/vdisk/vint_attr/Vext_attr/Voffset', substr( $data, $pos + 4, 42 ) );
			$name      = substr( $data, $pos + 46, $h['name_len'] );
			$entries[] = array(
				'name'   => $name,
				'crc'    => $h['crc'],
				'csize'  => $h['csize'],
				'usize'  => $h['usize'],
				'method' => $h['method'],
				'offset' => $h['offset'],
			);
			$pos += 46 + $h['name_len'] + $h['extra_len'] + $h['comment_len'];
		}
		return $entries;
	}

	/**
	 * Extract one entry's contents (verification helper).
	 *
	 * @param string $zip_path Zip.
	 * @param array  $entry    Entry from list_entries().
	 * @return string
	 */
	public static function read_entry( $zip_path, array $entry ) {
		$data = file_get_contents( $zip_path ); // phpcs:ignore
		$off  = $entry['offset'];
		if ( "PK\x03\x04" !== substr( $data, $off, 4 ) ) {
			throw new \RuntimeException( 'Bad local header.' );
		}
		$h    = unpack( 'vver/vflag/vmethod/vmtime/vmdate/Vcrc/Vcsize/Vusize/vname_len/vextra_len', substr( $data, $off + 4, 26 ) );
		$body = substr( $data, $off + 30 + $h['name_len'] + $h['extra_len'], $h['csize'] );
		if ( 8 === $h['method'] ) {
			$body = gzinflate( $body );
		}
		if ( crc32( $body ) !== $entry['crc'] && sprintf( '%u', crc32( $body ) ) !== sprintf( '%u', $entry['crc'] ) ) {
			throw new \RuntimeException( 'CRC mismatch for ' . $entry['name'] );
		}
		return $body;
	}
}

/**
 * Minimal pure-PHP ZIP writer (deflate), used when ext-zip is unavailable.
 */
class Zip_Writer {

	/**
	 * File handle.
	 *
	 * @var resource
	 */
	private $fh;

	/**
	 * Central directory records.
	 *
	 * @var array
	 */
	private $central = array();

	/**
	 * Current offset.
	 *
	 * @var int
	 */
	private $offset = 0;

	/**
	 * Open archive.
	 *
	 * @param string $path Path.
	 * @throws \RuntimeException On failure.
	 */
	public function __construct( $path ) {
		$this->fh = fopen( $path, 'wb' ); // phpcs:ignore
		if ( ! $this->fh ) {
			throw new \RuntimeException( 'Cannot create zip: ' . $path );
		}
	}

	/**
	 * Add a file from disk.
	 *
	 * @param string $source Source path.
	 * @param string $name   Name in archive.
	 */
	public function add_file( $source, $name ) {
		$contents = file_get_contents( $source ); // phpcs:ignore
		$this->add_string( $name, false === $contents ? '' : $contents, filemtime( $source ) );
	}

	/**
	 * Add an entry from a string.
	 *
	 * @param string   $name     Entry name.
	 * @param string   $contents Contents.
	 * @param int|null $mtime    Modification time.
	 */
	public function add_string( $name, $contents, $mtime = null ) {
		$name   = str_replace( '\\', '/', ltrim( $name, '/' ) );
		$mtime  = null === $mtime ? time() : $mtime;
		$crc    = crc32( $contents );
		$usize  = strlen( $contents );
		$defl   = gzdeflate( $contents, 6 );
		$method = 8;
		if ( false === $defl || strlen( $defl ) >= $usize ) {
			$defl   = $contents;
			$method = 0;
		}
		$csize = strlen( $defl );
		$d     = getdate( $mtime );
		$time  = ( $d['hours'] << 11 ) | ( $d['minutes'] << 5 ) | ( (int) ( $d['seconds'] / 2 ) );
		$date  = ( ( max( 1980, $d['year'] ) - 1980 ) << 9 ) | ( $d['mon'] << 5 ) | $d['mday'];
		$flag  = 0x0800; // UTF-8 names.

		$local = pack( 'VvvvvvVVVvv', 0x04034b50, 20, $flag, $method, $time, $date, $crc, $csize, $usize, strlen( $name ), 0 ) . $name;
		fwrite( $this->fh, $local ); // phpcs:ignore
		fwrite( $this->fh, $defl ); // phpcs:ignore

		$this->central[] = pack( 'VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, $flag, $method, $time, $date, $crc, $csize, $usize, strlen( $name ), 0, 0, 0, 0, 0, $this->offset ) . $name;
		$this->offset   += strlen( $local ) + $csize;
	}

	/**
	 * Finish the archive.
	 */
	public function close() {
		$cd_offset = $this->offset;
		$cd        = implode( '', $this->central );
		fwrite( $this->fh, $cd ); // phpcs:ignore
		$count = count( $this->central );
		fwrite( $this->fh, pack( 'VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen( $cd ), $cd_offset, 0 ) ); // phpcs:ignore
		fclose( $this->fh ); // phpcs:ignore
	}
}
