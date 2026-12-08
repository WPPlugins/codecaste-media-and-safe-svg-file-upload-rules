<?php
/**
 * SVG Security Controller and Pre-storage Sanitizer.
 *
 * Enforces strict SVG safety rules: disabled by default, pre-storage sanitization,
 * XML entity expansion (XXE) mitigation, script/event-handler scrubbing.
 *
 * @package GlobalUploadPolicyController
 */

namespace GlobalUploadPolicyController;

defined( 'ABSPATH' ) || exit;

/**
 * Class SVG_Security
 */
class SVG_Security {

	/**
	 * Disallowed SVG element tags.
	 */
	const BLOCKED_TAGS = array(
		'script',
		'foreignobject',
		'applet',
		'embed',
		'object',
		'iframe',
		'frame',
		'frameset',
		'audio',
		'video',
		'meta',
		'link',
		'handler',
		'listener',
		'animation',
		'prefetch',
		'discard',
		'base',
		'form',
		'input',
		'button',
		'textarea',
		'iframe',
	);

	/**
	 * Disallowed attributes (event handlers, etc.).
	 */
	const BLOCKED_ATTR_PREFIXES = array(
		'on', // onclick, onload, onerror, onmouseover, etc.
	);

	/**
	 * Check if SVG uploads are explicitly permitted by policy.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) Settings::get( 'svg_enabled', false );
	}

	/**
	 * Check if the host environment has required DOM and XML parser libraries.
	 *
	 * @return bool
	 */
	public static function is_sanitizer_ready() {
		return class_exists( '\DOMDocument' ) && function_exists( 'simplexml_load_string' ) && extension_loaded( 'libxml' );
	}

	/**
	 * Determines if a file is an SVG based on extension or MIME type.
	 *
	 * @param string $extension Extension.
	 * @param string $mime_type MIME type.
	 * @return bool
	 */
	public static function is_svg( $extension, $mime_type = '' ) {
		$ext  = strtolower( trim( $extension, '.' ) );
		$mime = strtolower( trim( $mime_type ) );
		return 'svg' === $ext || 'svgz' === $ext || 'image/svg+xml' === $mime || 'image/svg' === $mime;
	}

	/**
	 * Sanitizes an SVG file in place before final storage.
	 *
	 * @param string $file_path Absolute path to the temporary SVG file.
	 * @return bool True if safe and sanitized, false if rejected or failed.
	 */
	public static function sanitize_file( $file_path ) {
		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) || ! wp_is_writable( $file_path ) ) {
			return false;
		}

		if ( ! self::is_sanitizer_ready() ) {
			return false;
		}

		$max_parse = (int) apply_filters( 'gupc_svg_max_parse_bytes', 5 * 1024 * 1024 );
		$svg_limit = (int) Settings::get( 'svg_max_size_bytes', 1024 * 1024 );
		// The SVG size setting decides the limit; the parse cap only applies when no limit is set.
		if ( $svg_limit > 0 ) {
			$max_parse = $svg_limit;
		}
		$file_size = filesize( $file_path );
		if ( false === $file_size || $file_size > $max_parse ) {
			return false;
		}

		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		if ( $wp_filesystem ) {
			$raw_content = $wp_filesystem->get_contents( $file_path );
		} else {
			// Fallback if WP_Filesystem direct access is not initialized.
			// phpcs:ignore WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$raw_content = file_get_contents( $file_path );
		}

		if ( false === $raw_content || '' === trim( $raw_content ) ) {
			return false;
		}

		$clean_svg = self::sanitize_content( $raw_content );
		if ( false === $clean_svg ) {
			return false;
		}

		// Write sanitized content back to file.
		if ( $wp_filesystem ) {
			return (bool) $wp_filesystem->put_contents( $file_path, $clean_svg, FS_CHMOD_FILE );
		}

		// Fallback filesystem write.
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_put_contents, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$written = file_put_contents( $file_path, $clean_svg );
		return false !== $written;
	}

	/**
	 * Sanitizes SVG XML string content.
	 *
	 * @param string $svg Raw SVG content.
	 * @return string|false Sanitized SVG string or false if hostile/invalid.
	 */
	public static function sanitize_content( $svg ) {
		if ( ! is_string( $svg ) || '' === trim( $svg ) ) {
			return false;
		}

		// 0. Only UTF-8 / ASCII input is accepted. UTF-16/32 would hide markup from the byte-level checks below.
		if ( preg_match( '/^(\xFF\xFE|\xFE\xFF|\x00\x00\xFE\xFF)/', $svg ) || false !== strpos( $svg, "\0" ) ) {
			return false;
		}
		if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $svg, 'UTF-8' ) ) {
			return false;
		}
		if ( preg_match( '/<\?xml[^>]*encoding\s*=\s*[\'"](?!utf-8[\'"])[^\'"]*[\'"]/i', $svg ) ) {
			return false;
		}

		// 1. Check for XXE and DOCTYPE entity attacks before DOM parsing.
		if ( preg_match( '/<!DOCTYPE[^>\[]*\[/i', $svg ) || preg_match( '/<!ENTITY/i', $svg ) || preg_match( '/SYSTEM\s+[\'"][^\'"]+[\'"]/i', $svg ) ) {
			return false;
		}

		// 2. Disable external entity loading in libxml (defense in depth).
		$prev_entity_loader = false;
		if ( \PHP_VERSION_ID < 80000 && function_exists( 'libxml_disable_entity_loader' ) ) {
			// phpcs:ignore Generic.PHP.DeprecatedFunctions.Deprecated
			$prev_entity_loader = libxml_disable_entity_loader( true );
		}
		$prev_internal_errors = libxml_use_internal_errors( true );
		libxml_clear_errors();

		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Standard PHP DOM extension properties are camelCase.
		$dom                     = new \DOMDocument( '1.0', 'UTF-8' );
		$dom->formatOutput       = false;
		$dom->preserveWhiteSpace = false;

		// Load XML with security flags: no network, no entity expansion.
		$load_options = LIBXML_NONET | LIBXML_NOWARNING;
		if ( defined( 'LIBXML_NOENT' ) ) {
			// Do not resolve entities.
			$load_options &= ~LIBXML_NOENT;
		}

		$loaded = $dom->loadXML( $svg, $load_options );

		if ( \PHP_VERSION_ID < 80000 && function_exists( 'libxml_disable_entity_loader' ) ) {
			// phpcs:ignore Generic.PHP.DeprecatedFunctions.Deprecated
			libxml_disable_entity_loader( $prev_entity_loader );
		}
		libxml_use_internal_errors( $prev_internal_errors );

		if ( ! $loaded || ! $dom->documentElement ) {
			return false;
		}

		// Root element must be <svg>.
		if ( 'svg' !== strtolower( $dom->documentElement->localName ) ) {
			return false;
		}

		// Remove processing instructions (e.g. xml-stylesheet / XSLT) and any DOCTYPE from the output.
		foreach ( iterator_to_array( $dom->childNodes ) as $child ) {
			if ( in_array( $child->nodeType, array( XML_PI_NODE, XML_DOCUMENT_TYPE_NODE, XML_COMMENT_NODE ), true ) ) {
				$dom->removeChild( $child );
			}
		}

		foreach ( iterator_to_array( ( new \DOMXPath( $dom ) )->query( '//comment()' ) ) as $comment ) {
			$comment->parentNode->removeChild( $comment );
		}

		// 3. Walk all DOM nodes and remove malicious elements & attributes.
		$xpath = new \DOMXPath( $dom );

		// Strip forbidden element tags.
		foreach ( self::BLOCKED_TAGS as $tag ) {
			$nodes = $xpath->query( '//*[translate(local-name(), "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz") = "' . $tag . '"]' );
			if ( $nodes ) {
				foreach ( $nodes as $node ) {
					$node->parentNode->removeChild( $node );
				}
			}
		}

		// Strip animation elements that target href (can inject javascript: URLs at runtime).
		$anims = $xpath->query( '//*[local-name()="set" or local-name()="animate" or local-name()="animatetransform" or local-name()="animatemotion"][contains(translate(@attributeName,"HREF","href"),"href")]' );
		if ( $anims ) {
			foreach ( iterator_to_array( $anims ) as $node ) {
				$node->parentNode->removeChild( $node );
			}
		}

		// Neutralise dangerous CSS in <style> elements.
		$styles = $xpath->query( '//*[local-name()="style"]' );
		if ( $styles ) {
			foreach ( $styles as $node ) {
				$node->textContent = self::clean_css( $node->textContent );
			}
		}

		// Inspect all remaining elements and clean attributes.
		$all_nodes = $xpath->query( '//*' );
		if ( $all_nodes ) {
			foreach ( $all_nodes as $element ) {
				if ( ! $element instanceof \DOMElement || ! $element->hasAttributes() ) {
					continue;
				}

				$attrs_to_remove = array();
				foreach ( $element->attributes as $attr ) {
					$attr_name  = strtolower( $attr->localName ? $attr->localName : $attr->nodeName );
					$attr_value = trim( $attr->nodeValue );

					// Remove event handlers (onload, onclick, etc.).
					foreach ( self::BLOCKED_ATTR_PREFIXES as $prefix ) {
						if ( 0 === strpos( $attr_name, $prefix ) ) {
							$attrs_to_remove[] = $attr->nodeName;
							continue 2;
						}
					}

					// Sanitise inline CSS.
					if ( 'style' === $attr_name ) {
						$cleaned = self::clean_css( $attr->nodeValue );
						if ( $cleaned !== $attr->nodeValue ) {
							$attr->nodeValue = $cleaned;
						}
					}

					// External references: only same-document fragments are allowed (links on <a> may be external http/https).
					if ( 'href' === $attr->localName && 0 !== strpos( $attr_value, '#' ) ) {
						$is_anchor = 'a' === strtolower( $element->localName );
						if ( ! ( $is_anchor && preg_match( '#^(https?:|mailto:|/|\.)#i', $attr_value ) ) ) {
							$attrs_to_remove[] = $attr->nodeName;
							continue;
						}
					}

					// Remove javascript: and data: URIs in href, src, action, etc.
					$decoded_value = rawurldecode( $attr_value );
					$decoded_value = preg_replace( '/\s+/', '', strtolower( $decoded_value ) );
					if ( preg_match( '/^(javascript|vbscript|data):/i', $decoded_value ) ) {
						$attrs_to_remove[] = $attr->nodeName;
					}
				}

				foreach ( $attrs_to_remove as $attr_name ) {
					$element->removeAttribute( $attr_name );
				}
			}
		}

		$clean = $dom->saveXML();
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		return false !== $clean ? $clean : false;
	}

	/**
	 * Strips @import, expression() and non-fragment url() references from CSS.
	 *
	 * @param string $css CSS text.
	 * @return string
	 */
	private static function clean_css( $css ) {
		$css = str_replace( '\\', '', (string) $css ); // CSS escapes (\75rl) can hide keywords.
		$css = preg_replace( '/@import[^;]*;?/i', '', (string) $css );
		$css = preg_replace( '/expression\s*\(/i', '(', $css );
		$css = preg_replace( '/-moz-binding\s*:[^;}]*/i', '', $css );
		$css = preg_replace( '/url\(\s*[\'"]?\s*(?!#)(?:[^()]|\([^()]*\))*\)/i', 'none', $css );
		return $css;
	}
}
