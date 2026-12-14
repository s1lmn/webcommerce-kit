<?php
/**
 * Closed UTF-8 feed grammar. No external loading, user callbacks or stored uploads.
 *
 * @package WebCommerceKit
 */
namespace WCK;

defined( 'ABSPATH' ) || exit;

final class Feed {
	public const MAX_BYTES = 2097152;
	public const MAX_ROWS  = 1000;
	public const FIELDS    = array( 'sku', 'name', 'price', 'stock', 'category', 'type', 'parent', 'option' );

	public static function remote( string $url ): string {
		if ( ! Store::trusted( $url ) ) {
			throw new \InvalidArgumentException( 'unsafe_source' );
		}
		$result = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 8,
				'redirection'         => 0,
				'limit_response_size' => self::MAX_BYTES + 1,
			)
		);
		if ( is_wp_error( $result ) || 200 !== wp_remote_retrieve_response_code( $result ) ) {
			throw new \RuntimeException( 'source_unavailable' );
		}
		return wp_remote_retrieve_body( $result );
	}

	public static function parse( string $data, string $format, array $mapping = array() ): array {
		if ( '' === trim( $data ) || strlen( $data ) > self::MAX_BYTES || str_contains( $data, "\x00" )
			|| str_starts_with( $data, "PK\x03\x04" ) || ! mb_check_encoding( $data, 'UTF-8' ) ) {
			throw new \InvalidArgumentException( 'invalid_file' );
		}
		$data    = preg_replace( '/^\xEF\xBB\xBF/', '', $data );
		$records = match ( $format ) {
			'csv' => self::csv_rows( $data ),
			'xml', 'yml' => self::xml_rows( $data, $format ),
			default => throw new \InvalidArgumentException( 'unsupported_format' ),
		};
		if ( empty( $records ) || count( $records ) > self::MAX_ROWS ) {
			throw new \InvalidArgumentException( 'row_limit' );
		}
		foreach ( $mapping as $key => $column ) {
			if ( ! in_array( $key, self::FIELDS, true ) || ! is_string( $column ) || ! preg_match( '/^[\pL\pN _.-]{1,64}$/uD', $column ) ) {
				throw new \InvalidArgumentException( 'bad_mapping' );
			}
		}
		$result  = array();
		$seen    = array();
		$options = array();
		foreach ( $records as $index => $row ) {
			$product = array();
			foreach ( self::FIELDS as $field ) {
				$product[ $field ] = trim( (string) ( $row[ $mapping[ $field ] ?? $field ] ?? '' ) );
			}
			$product['type'] = $product['type'] ? $product['type'] : 'simple';
			$reason          = self::validate( $product );
			$sku             = strtolower( $product['sku'] );
			$parent          = strtolower( $product['parent'] );
			$key             = mb_strtolower( $parent . ':' . $product['option'] );
			if ( ! $reason && isset( $seen[ $sku ] ) ) {
				$reason = 'duplicate_sku';
			}
			if ( ! $reason && 'variation' === $product['type'] && ( isset( $options[ $key ] ) || ( isset( $seen[ $parent ] ) && 'variable' !== $seen[ $parent ] ) ) ) {
				$reason = 'variation_conflict';
			}
			if ( ! $reason ) {
				$seen[ $sku ] = $product['type'];
				if ( 'variation' === $product['type'] ) {
					$options[ $key ] = true;
				}
			}
			$result[] = array(
				'line'    => $index + 1,
				'product' => $product,
				'reason'  => $reason,
			);
		}
		return $result;
	}

	public static function sku( string $sku ): bool {
		return (bool) preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,79}$/D', $sku );
	}

	private static function validate( array $product ): string {
		if ( ! self::sku( $product['sku'] ) ) {
			return 'missing_or_invalid_sku';
		}
		foreach ( array(
			'name'     => 160,
			'category' => 90,
			'option'   => 60,
		) as $key => $limit ) {
			$value = $product[ $key ];
			if ( mb_strlen( $value ) > $limit || preg_match( '/[<>\x00-\x1f]|^[=+@-]/u', $value ) ) {
				return 'invalid_text';
			}
		}
		if ( '' === $product['name'] || '' === $product['category'] ) {
			return 'missing_fields';
		}
		if ( ! preg_match( '/^\d{1,9}(?:\.\d{1,2})?$/D', $product['price'] ) || (float) $product['price'] <= 0 ) {
			return 'invalid_price';
		}
		if ( ! preg_match( '/^\d{1,7}$/D', $product['stock'] ) ) {
			return 'invalid_stock';
		}
		if ( ! in_array( $product['type'], array( 'simple', 'variable', 'variation' ), true ) ) {
			return 'unsupported_type';
		}
		if ( 'variation' === $product['type'] ) {
			if ( ! self::sku( $product['parent'] ) || '' === $product['option'] || str_contains( $product['option'], '|' ) || 0 === strcasecmp( $product['parent'], $product['sku'] ) ) {
				return 'variation_conflict';
			}
		} elseif ( '' !== $product['option'] || '' !== $product['parent'] ) {
			return 'variation_conflict';
		}
		return '';
	}

	private static function csv_rows( string $data ): array {
		$first     = strtok( $data, "\r\n" );
		$delimiter = substr_count( $first, ';' ) > substr_count( $first, ',' ) ? ';' : ',';
		$stream    = fopen( 'php://temp', 'w+' );
		fwrite( $stream, $data );
		rewind( $stream );
		$rows = array();
		try {
			$raw     = fgetcsv( $stream, 0, $delimiter, '"', '' );
			$headers = array_map( 'trim', $raw ? $raw : array() );
			if ( count( $headers ) < 5 || count( $headers ) > 32 || in_array( '', $headers, true ) || count( $headers ) !== count( array_unique( $headers ) ) ) {
				throw new \InvalidArgumentException( 'bad_header' );
			}
			while ( ! feof( $stream ) ) {
				$row = fgetcsv( $stream, 0, $delimiter, '"', '' );
				if ( false === $row ) {
					break;
				}
				if ( array( null ) === $row ) {
					continue;
				}
				if ( count( $headers ) !== count( $row ) || count( $rows ) >= self::MAX_ROWS ) {
					throw new \InvalidArgumentException( 'bad_csv_shape' );
				}
				$rows[] = array_combine( $headers, $row );
			}
		} finally {
			fclose( $stream );
		}
		return $rows;
	}

	private static function xml_rows( string $data, string $format ): array {
		if ( preg_match( '/<!\s*(?:DOCTYPE|ENTITY)|<\?xml[^>]*encoding\s*=\s*["\'](?!UTF-8)/i', $data ) ) {
			throw new \InvalidArgumentException( 'unsafe_xml' );
		}
		$old = libxml_use_internal_errors( true );
		try {
			$xml = simplexml_load_string( $data, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT );
			if ( false === $xml || libxml_get_errors() || ! empty( $xml->getDocNamespaces( true ) ) ) {
				throw new \InvalidArgumentException( 'invalid_xml' );
			}
			$categories = array();
			if ( 'yml' === $format && 'yml_catalog' === $xml->getName() ) {
				foreach ( $xml->shop->categories->category as $category ) {
					$categories[ (string) $category['id'] ] = (string) $category;
				}
				$entries = $xml->shop->offers->offer;
			} elseif ( 'xml' === $format && 'products' === $xml->getName() ) {
				$entries = $xml->product;
			} else {
				throw new \InvalidArgumentException( 'invalid_xml_root' );
			}
			$rows = array();
			foreach ( $entries as $entry ) {
				if ( count( $rows ) >= self::MAX_ROWS || count( $entry->children() ) > 32 ) {
					throw new \InvalidArgumentException( 'row_limit' );
				}
				$row = array();
				foreach ( $entry->children() as $field => $value ) {
					if ( count( $value->children() ) || isset( $row[ $field ] ) ) {
						throw new \InvalidArgumentException( 'invalid_xml_fields' );
					}
					$row[ $field ] = (string) $value;
				}
				$row['sku']      ??= $row['vendorCode'] ?? (string) $entry['id'];
				$row['category'] ??= $categories[ $row['categoryId'] ?? '' ] ?? '';
				$row['stock']    ??= $row['count'] ?? '';
				$rows[]            = $row;
			}
			return $rows;
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $old );
		}
	}

	public static function csv( array $headers, array $rows ): string {
		$handle = fopen( 'php://temp', 'w+' );
		fputcsv( $handle, $headers, ',', '"', '' );
		foreach ( $rows as $row ) {
			$values = array_map(
				static function ( $value ) {
					$value = (string) $value;
					return preg_match( '/^\s*[=+\-@]|^[\t\r\n]/', $value ) ? "'" . $value : $value;
				},
				$row
			);
			fputcsv( $handle, $values, ',', '"', '' );
		}
		rewind( $handle );
		$csv = stream_get_contents( $handle );
		fclose( $handle );
		return $csv;
	}

	/** Local YML interchange profile; no marketplace certification assumed. */
	public static function yml( array $rows, string $store, string $url, string $currency ): string {
		$out = new \XMLWriter();
		$out->openMemory();
		$out->startDocument( '1.0', 'UTF-8' );
		$out->startElement( 'yml_catalog' );
		$out->writeAttribute( 'date', gmdate( 'Y-m-d H:i' ) );
		$out->startElement( 'shop' );
		$out->writeElement( 'name', $store );
		$out->writeElement( 'company', $store );
		$out->writeElement( 'url', $url );
		$out->startElement( 'currencies' );
		$out->startElement( 'currency' );
		$out->writeAttribute( 'id', $currency );
		$out->writeAttribute( 'rate', '1' );
		$out->endElement();
		$out->endElement();
		$categories = array();
		$out->startElement( 'categories' );
		foreach ( $rows as $row ) {
			if ( ! isset( $categories[ $row['category'] ] ) ) {
				$categories[ $row['category'] ] = count( $categories ) + 1;
				$out->startElement( 'category' );
				$out->writeAttribute( 'id', (string) $categories[ $row['category'] ] );
				$out->text( $row['category'] );
				$out->endElement();
			}
		}
		$out->endElement();
		$out->startElement( 'offers' );
		foreach ( $rows as $item ) {
			$out->startElement( 'offer' );
			$out->writeAttribute( 'id', $item['sku'] );
			$out->writeAttribute( 'available', (int) $item['stock'] > 0 ? 'true' : 'false' );
			$out->writeElement( 'currencyId', $currency );
			$out->writeElement( 'categoryId', (string) $categories[ $item['category'] ] );
			foreach ( self::FIELDS as $field ) {
				if ( 'category' !== $field ) {
					$out->writeElement( $field, (string) $item[ $field ] );
				}
			}
			$out->endElement();
		}
		$out->endElement();
		$out->endElement();
		$out->endElement();
		$out->endDocument();
		return $out->outputMemory();
	}
}
