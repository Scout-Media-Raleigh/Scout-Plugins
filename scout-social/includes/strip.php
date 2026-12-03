<?php
/**
 * Location data out of what clients send.
 *
 * A phone photo can carry where it was taken and on what camera, in its EXIF, XMP and IPTC
 * blocks; a phone video carries its location as an ISO 6709 string ("+35.5951-078.7998/").
 * Each format is edited in place without re-encoding, so the picture itself is untouched. The
 * one exception is a sideways JPEG, which is turned upright first, because the tag that says
 * which way is up goes with the rest.
 *
 * @package Scout_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Strip a kept file by its type. GIF and WebM have no location field.
 *
 * @param string $path The file, already under its random name.
 * @param string $ext  jpg, png, webp, gif, mp4, mov or webm (from its content, never its name).
 */
function scout_social_strip_meta( string $path, string $ext ): bool {
	switch ( $ext ) {
		case 'jpg':
			return scout_social_strip_jpeg( $path );
		case 'png':
			return scout_social_strip_png( $path );
		case 'webp':
			return scout_social_strip_webp( $path );
		case 'mp4':
		case 'mov':
			return scout_social_strip_video( $path );
		default:
			return true;
	}
}

/** JPEG: turn it upright, then drop APP1 (EXIF, XMP), APP13 (IPTC) and comments. Colour (APP2) stays. */
function scout_social_strip_jpeg( string $path ): bool {
	$ed = wp_get_image_editor( $path );
	if ( ! is_wp_error( $ed ) && method_exists( $ed, 'maybe_exif_rotate' ) && true === $ed->maybe_exif_rotate() ) {
		$ed->save( $path, 'image/jpeg' );
	}
	$in = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- our own kept file.
	if ( "\xFF\xD8" !== substr( $in, 0, 2 ) ) {
		return false;
	}
	$out = "\xFF\xD8";
	$i   = 2;
	$n   = strlen( $in );
	while ( $i + 2 <= $n ) {
		if ( "\xFF" !== $in[ $i ] ) {
			return false;
		}
		$marker = ord( $in[ $i + 1 ] );
		if ( 0xFF === $marker ) {
			++$i; // A fill byte.
			continue;
		}
		if ( 0xDA === $marker || 0xD9 === $marker ) {
			$out .= substr( $in, $i ); // The picture itself follows: copied as it is.
			break;
		}
		if ( 0x01 === $marker || ( $marker >= 0xD0 && $marker <= 0xD7 ) ) {
			$out .= substr( $in, $i, 2 );
			$i   += 2;
			continue;
		}
		if ( $i + 4 > $n ) {
			return false;
		}
		$len = unpack( 'n', substr( $in, $i + 2, 2 ) )[1];
		if ( $len < 2 || $i + 2 + $len > $n ) {
			return false;
		}
		if ( ! in_array( $marker, array( 0xE1, 0xED, 0xFE ), true ) ) {
			$out .= substr( $in, $i, 2 + $len );
		}
		$i += 2 + $len;
	}
	return false !== file_put_contents( $path, $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
}

/** PNG: drop the eXIf chunk and the text chunks. */
function scout_social_strip_png( string $path ): bool {
	$in = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- our own kept file.
	if ( "\x89PNG\r\n\x1a\n" !== substr( $in, 0, 8 ) ) {
		return false;
	}
	$out = substr( $in, 0, 8 );
	$i   = 8;
	$n   = strlen( $in );
	while ( $i + 12 <= $n ) {
		$len  = unpack( 'N', substr( $in, $i, 4 ) )[1];
		$type = substr( $in, $i + 4, 4 );
		if ( $i + 12 + $len > $n ) {
			return false;
		}
		if ( ! in_array( $type, array( 'eXIf', 'tEXt', 'zTXt', 'iTXt' ), true ) ) {
			$out .= substr( $in, $i, 12 + $len );
		}
		$i += 12 + $len;
		if ( 'IEND' === $type ) {
			break;
		}
	}
	return false !== file_put_contents( $path, $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
}

/** WebP: drop the EXIF and XMP chunks and clear their flags in the VP8X header. */
function scout_social_strip_webp( string $path ): bool {
	$in = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- our own kept file.
	if ( 'RIFF' !== substr( $in, 0, 4 ) || 'WEBP' !== substr( $in, 8, 4 ) ) {
		return false;
	}
	$body = '';
	$i    = 12;
	$n    = strlen( $in );
	while ( $i + 8 <= $n ) {
		$type = substr( $in, $i, 4 );
		$len  = unpack( 'V', substr( $in, $i + 4, 4 ) )[1];
		if ( $i + 8 + $len > $n ) {
			return false;
		}
		$chunk = substr( $in, $i, 8 + $len + ( $len & 1 ) );
		if ( 'VP8X' === $type && strlen( $chunk ) > 8 ) {
			$chunk[8] = chr( ord( $chunk[8] ) & ~0x0C );
		}
		if ( 'EXIF' !== $type && 'XMP ' !== $type ) {
			$body .= $chunk;
		}
		$i += 8 + $len + ( $len & 1 );
	}
	return false !== file_put_contents( $path, 'RIFF' . pack( 'V', 4 + strlen( $body ) ) . 'WEBP' . $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
}

/**
 * MP4 and MOV: blank the location in the movie's metadata boxes (moov → udta and meta), digit
 * for digit, so every length stays the same and the file stays valid. The video data is never
 * read: only the moov box, found by walking the top-level boxes.
 */
function scout_social_strip_video( string $path ): bool {
	$fh = fopen( $path, 'r+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	if ( ! $fh ) {
		return false;
	}
	$end = (int) filesize( $path );
	$pos = 0;
	while ( $pos + 8 <= $end ) {
		fseek( $fh, $pos );
		$head = (string) fread( $fh, 16 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( strlen( $head ) < 8 ) {
			break;
		}
		$size = unpack( 'N', substr( $head, 0, 4 ) )[1];
		$type = substr( $head, 4, 4 );
		$hlen = 8;
		if ( 1 === $size && strlen( $head ) >= 16 ) {
			$size = unpack( 'J', substr( $head, 8, 8 ) )[1];
			$hlen = 16;
		} elseif ( 0 === $size ) {
			$size = $end - $pos;
		}
		if ( $size < $hlen || $pos + $size > $end ) {
			break;
		}
		if ( 'moov' === $type && $size <= 64 * MB_IN_BYTES ) {
			fseek( $fh, $pos + $hlen );
			$moov = (string) fread( $fh, $size - $hlen ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			$new  = scout_social_unlocate_moov( $moov );
			if ( $new !== $moov && strlen( $new ) === strlen( $moov ) ) {
				fseek( $fh, $pos + $hlen );
				fwrite( $fh, $new ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			}
		}
		$pos += $size;
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	return true;
}

/** Every ISO 6709 location in moov's udta and meta boxes, its digits turned to zeros. */
function scout_social_unlocate_moov( string $moov ): string {
	$i = 0;
	$n = strlen( $moov );
	while ( $i + 8 <= $n ) {
		$size = unpack( 'N', substr( $moov, $i, 4 ) )[1];
		$type = substr( $moov, $i + 4, 4 );
		if ( $size < 8 || $i + $size > $n ) {
			break;
		}
		if ( 'udta' === $type || 'meta' === $type ) {
			$box  = substr( $moov, $i, $size );
			$box  = (string) preg_replace_callback(
				'#[+-]\d{2,6}(?:\.\d+)?[+-]\d{3,7}(?:\.\d+)?(?:[+-]\d+(?:\.\d+)?)?(?:CRS[^/]{0,24})?/#',
				static fn( array $m ): string => (string) preg_replace( '/\d/', '0', $m[0] ),
				$box
			);
			$moov = substr_replace( $moov, $box, $i, $size );
		}
		$i += $size;
	}
	return $moov;
}
