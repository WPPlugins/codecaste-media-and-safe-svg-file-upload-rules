<?php
/**
 * Settings Repository and Sanitizer.
 *
 * Manages plugin configuration, size unit conversions, and sanitization.
 *
 * @package GlobalUploadPolicyController
 */

namespace GlobalUploadPolicyController;

defined( 'ABSPATH' ) || exit;

/**
 * Class Settings
 */
final class Settings {

	const OPTION_NAME = 'gupc_settings';

	const UNIT_B  = 'B';
	const UNIT_KB = 'KB';
	const UNIT_MB = 'MB';
	const UNIT_GB = 'GB';

	const BYTES_PER_KB = 1024;
	const BYTES_PER_MB = 1048576;      // 1024 * 1024
	const BYTES_PER_GB = 1073741824;   // 1024 * 1024 * 1024

	/**
	 * Default plugin settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enforcement_enabled'   => true,
			'third_party_enforcement' => true,
			'global_max_size_bytes' => 5 * self::BYTES_PER_MB, // 5 MB
			'svg_enabled'           => false, // Disabled by default for security!
			'svg_max_size_bytes'      => 1 * self::BYTES_PER_MB, // 1 MB
			'ungroup_codecaste_menus' => false,
		);
	}

	/**
	 * Retrieve all active settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * Retrieve a single setting.
	 *
	 * @param string $key           Setting key.
	 * @param mixed  $default_value Fallback value.
	 * @return mixed
	 */
	public static function get( $key, $default_value = null ) {
		$all = self::get_all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $default_value;
	}

	/**
	 * Sanitize raw input settings.
	 *
	 * @param array $input Raw input.
	 * @return array Sanitized settings.
	 */
	public static function sanitize( array $input ) {
		$defaults = self::defaults();
		$clean    = array();

		// Enforcement toggle.
		$clean['enforcement_enabled'] = ! empty( $input['enforcement_enabled'] );

		// Third-party plugin upload enforcement toggle.
		$clean['third_party_enforcement'] = ! empty( $input['third_party_enforcement'] );

		// Global limit calculation from value + unit or direct bytes.
		if ( isset( $input['global_size_val'] ) && isset( $input['global_size_unit'] ) ) {
			$val                            = floatval( $input['global_size_val'] );
			$unit                           = strtoupper( sanitize_text_field( $input['global_size_unit'] ) );
			$clean['global_max_size_bytes'] = self::convert_to_bytes( $val, $unit );
		} elseif ( isset( $input['global_max_size_bytes'] ) ) {
			$clean['global_max_size_bytes'] = max( 1, (int) $input['global_max_size_bytes'] );
		} else {
			$clean['global_max_size_bytes'] = $defaults['global_max_size_bytes'];
		}

		// Minimum bounds check (at least 1 byte, max 100 GB sanity ceiling).
		if ( $clean['global_max_size_bytes'] < 1 || $clean['global_max_size_bytes'] > ( 100 * self::BYTES_PER_GB ) ) {
			$clean['global_max_size_bytes'] = $defaults['global_max_size_bytes'];
		}

		// SVG permission & size limit.
		$clean['svg_enabled'] = ! empty( $input['svg_enabled'] );
		if ( isset( $input['svg_size_val'] ) && isset( $input['svg_size_unit'] ) ) {
			$clean['svg_max_size_bytes'] = self::convert_to_bytes( floatval( $input['svg_size_val'] ), strtoupper( sanitize_text_field( $input['svg_size_unit'] ) ) );
		} elseif ( isset( $input['svg_max_size_bytes'] ) ) {
			$clean['svg_max_size_bytes'] = max( 1, (int) $input['svg_max_size_bytes'] );
		} else {
			$clean['svg_max_size_bytes'] = $defaults['svg_max_size_bytes'];
		}
		if ( $clean['svg_max_size_bytes'] < 1 ) {
			$clean['svg_max_size_bytes'] = $defaults['svg_max_size_bytes'];
		}

		// CodeCaste Folder Menu toggle (OFF = grouped under CodeCaste, ON = separate normal menus).
		$clean['ungroup_codecaste_menus'] = ! empty( $input['ungroup_codecaste_menus'] ) && \GlobalUploadPolicyController\Admin\Menu_Folder::has_multiple_plugins();

		return $clean;
	}

	/**
	 * Persists settings to WordPress database without autoloading.
	 *
	 * @param array $input Raw input.
	 * @return array Clean saved settings.
	 */
	public static function save( array $input ) {
		$current = self::get_all();
		$merged  = array_merge( $current, $input );
		$clean   = self::sanitize( $merged );
		update_option( self::OPTION_NAME, $clean, false );
		return $clean;
	}

	/**
	 * Convert numeric value and unit to integer bytes using standard 1024 base.
	 *
	 * @param float  $value Magnitude.
	 * @param string $unit  B, KB, MB, or GB.
	 * @return int Bytes.
	 */
	public static function convert_to_bytes( $value, $unit ) {
		$val = max( 0.0, (float) $value );
		if ( is_nan( $val ) || is_infinite( $val ) ) {
			return 0;
		}
		switch ( strtoupper( trim( $unit ) ) ) {
			case self::UNIT_GB:
				return self::clamp_bytes( $val * self::BYTES_PER_GB );
			case self::UNIT_MB:
				return self::clamp_bytes( $val * self::BYTES_PER_MB );
			case self::UNIT_KB:
				return self::clamp_bytes( $val * self::BYTES_PER_KB );
			case self::UNIT_B:
			default:
				return self::clamp_bytes( $val );
		}
	}

	/**
	 * Rounds and clamps a float byte value into the safe integer range.
	 *
	 * @param float $bytes Bytes.
	 * @return int
	 */
	private static function clamp_bytes( $bytes ) {
		return (int) min( round( $bytes ), (float) PHP_INT_MAX / 2 );
	}

	/**
	 * Format integer bytes to a human-readable string.
	 *
	 * @param int $bytes     Number of bytes.
	 * @param int $precision Decimal places.
	 * @return string Formatted size, e.g. "5.00 MB".
	 */
	public static function format_bytes( $bytes, $precision = 2 ) {
		$bytes = max( 0, (int) $bytes );
		$unit  = 'B';
		$value = $bytes;
		if ( $bytes >= self::BYTES_PER_GB ) {
			$value = $bytes / self::BYTES_PER_GB;
			$unit  = 'GB';
		} elseif ( $bytes >= self::BYTES_PER_MB ) {
			$value = $bytes / self::BYTES_PER_MB;
			$unit  = 'MB';
		} elseif ( $bytes >= self::BYTES_PER_KB ) {
			$value = $bytes / self::BYTES_PER_KB;
			$unit  = 'KB';
		}
		if ( 'B' === $unit ) {
			return sprintf( '%d B', $bytes );
		}
		// Trim trailing zeros so 5.00 KB reads as 5 KB.
		$number = rtrim( rtrim( sprintf( '%.*f', $precision, $value ), '0' ), '.' );
		return $number . ' ' . $unit;
	}

	/**
	 * Split a byte value into best-matching magnitude and unit.
	 *
	 * @param int $bytes Bytes.
	 * @return array array( 'value' => float, 'unit' => string )
	 */
	public static function split_bytes( $bytes ) {
		$bytes = max( 0, (int) $bytes );
		if ( $bytes >= self::BYTES_PER_GB && 0 === ( $bytes % self::BYTES_PER_MB ) ) {
			return array(
				'value' => round( $bytes / self::BYTES_PER_GB, 2 ),
				'unit'  => self::UNIT_GB,
			);
		}
		if ( $bytes >= self::BYTES_PER_MB && 0 === ( $bytes % self::BYTES_PER_KB ) ) {
			return array(
				'value' => round( $bytes / self::BYTES_PER_MB, 2 ),
				'unit'  => self::UNIT_MB,
			);
		}
		if ( $bytes >= self::BYTES_PER_KB ) {
			return array(
				'value' => round( $bytes / self::BYTES_PER_KB, 2 ),
				'unit'  => self::UNIT_KB,
			);
		}
		return array(
			'value' => (float) $bytes,
			'unit'  => self::UNIT_B,
		);
	}
}
