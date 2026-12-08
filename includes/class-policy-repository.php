<?php
/**
 * Policy Repository.
 *
 * Persists, indexes, and queries per-extension upload rules, aliases, and blocklists.
 *
 * @package GlobalUploadPolicyController
 */

namespace GlobalUploadPolicyController;

defined( 'ABSPATH' ) || exit;

/**
 * Class Policy_Repository
 */
class Policy_Repository {

	const OPTION_RULES = 'gupc_extension_rules';

	/**
	 * Extensions that WordPress treats as the same file type. A rule for one member also
	 * applies to the others unless that member has a rule of its own.
	 */
	const EXTENSION_GROUPS = array(
		array( 'jpg', 'jpeg', 'jpe' ),
		array( 'tif', 'tiff' ),
	);

	/**
	 * Default initial rules created on activation.
	 *
	 * @return array
	 */
	public static function default_rules() {
		// No rules are created on first install; the global default limit applies until the user adds one.
		return array();
	}

	/**
	 * Resolution presets offered in the rule form dropdown.
	 *
	 * @return array Value ("WIDTHxHEIGHT") => label.
	 */
	public static function resolution_presets() {
		return array(
			'512x512'   => __( '512 × 512 px (Icon)', 'codecaste-media-and-safe-svg-file-upload-rules' ),
			'1080x1080' => __( '1080 × 1080 px (Square)', 'codecaste-media-and-safe-svg-file-upload-rules' ),
			'1280x720'  => __( '1280 × 720 px (HD)', 'codecaste-media-and-safe-svg-file-upload-rules' ),
			'1920x1080' => __( '1920 × 1080 px (Full HD)', 'codecaste-media-and-safe-svg-file-upload-rules' ),
			'2560x1440' => __( '2560 × 1440 px (QHD / 2K)', 'codecaste-media-and-safe-svg-file-upload-rules' ),
			'2560x2560' => __( '2560 × 2560 px (WordPress large-image size)', 'codecaste-media-and-safe-svg-file-upload-rules' ),
			'3840x2160' => __( '3840 × 2160 px (4K UHD)', 'codecaste-media-and-safe-svg-file-upload-rules' ),
		);
	}

	/**
	 * Standard file extensions offered in the "Add rule" dropdown, grouped by type.
	 *
	 * @return array Group label => list of extensions.
	 */
	public static function standard_extensions() {
		return array(
			__( 'Images', 'codecaste-media-and-safe-svg-file-upload-rules' )     => array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'ico', 'tif', 'tiff', 'heic' ),
			__( 'Documents', 'codecaste-media-and-safe-svg-file-upload-rules' )  => array( 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'txt', 'csv' ),
			__( 'Video', 'codecaste-media-and-safe-svg-file-upload-rules' )      => array( 'mp4', 'm4v', 'mov', 'avi', 'wmv', 'webm', 'ogv', 'mkv', '3gp' ),
			__( 'Audio', 'codecaste-media-and-safe-svg-file-upload-rules' )      => array( 'mp3', 'wav', 'ogg', 'm4a', 'flac', 'aac' ),
			__( 'Archives', 'codecaste-media-and-safe-svg-file-upload-rules' )   => array( 'zip', 'rar', '7z', 'tar', 'gz' ),
			__( 'Data files', 'codecaste-media-and-safe-svg-file-upload-rules' )    => array( 'json', 'xml' ),
			__( 'Executables and scripts', 'codecaste-media-and-safe-svg-file-upload-rules' ) => array( 'exe', 'bat', 'sh', 'bin', 'msi', 'php', 'js', 'py' ),
		);
	}

	/**
	 * Retrieve all stored rules.
	 *
	 * @return array Normalized rules array keyed by primary extension.
	 */
	public function get_all() {
		$rules = get_option( self::OPTION_RULES, null );
		if ( null === $rules ) {
			// First run: initialize defaults.
			$rules = self::default_rules();
			update_option( self::OPTION_RULES, $rules, false );
		}
		return is_array( $rules ) ? $rules : array();
	}

	/**
	 * Normalizes an extension string (strips dots, whitespace, lowercase).
	 *
	 * @param string $extension Raw extension.
	 * @return string Normalized extension without leading dot.
	 */
	public static function normalize_extension( $extension ) {
		$ext = strtolower( trim( (string) $extension ) );
		$ext = ltrim( $ext, '.' );
		return preg_replace( '/[^a-z0-9]/', '', $ext );
	}

	/**
	 * Find an active rule for a given extension (checks primary and aliases).
	 *
	 * @param string $extension Extension to match.
	 * @return array|null Rule array or null if no rule matches.
	 */
	public function find_by_extension( $extension ) {
		$ext = self::normalize_extension( $extension );
		if ( '' === $ext ) {
			return null;
		}

		$rules = $this->get_all();

		// Check direct match.
		if ( isset( $rules[ $ext ] ) ) {
			return $rules[ $ext ];
		}

		// Check aliases.
		foreach ( $rules as $rule ) {
			if ( ! empty( $rule['aliases'] ) && is_array( $rule['aliases'] ) ) {
				foreach ( $rule['aliases'] as $alias ) {
					if ( self::normalize_extension( $alias ) === $ext ) {
						return $rule;
					}
				}
			}
		}

		// Check built-in equivalent extensions (e.g. a "jpg" rule also covers "jpeg" and "jpe").
		foreach ( self::EXTENSION_GROUPS as $group ) {
			if ( ! in_array( $ext, $group, true ) ) {
				continue;
			}
			foreach ( $group as $sibling ) {
				if ( $sibling !== $ext && isset( $rules[ $sibling ] ) ) {
					return $rules[ $sibling ];
				}
			}
		}

		return null;
	}

	/**
	 * Get a rule by its unique ID.
	 *
	 * @param string $rule_id Rule identifier.
	 * @return array|null
	 */
	public function get_by_id( $rule_id ) {
		$rules = $this->get_all();
		foreach ( $rules as $rule ) {
			if ( isset( $rule['id'] ) && $rule['id'] === $rule_id ) {
				return $rule;
			}
		}
		return null;
	}

	/**
	 * Retrieve a rule by either its extension or its ID.
	 *
	 * @param string $key Extension or rule ID.
	 * @return array|null
	 */
	public function get_rule( $key ) {
		$by_ext = $this->find_by_extension( $key );
		if ( null !== $by_ext ) {
			return $by_ext;
		}
		return $this->get_by_id( $key );
	}

	/**
	 * Save or update an extension rule.
	 *
	 * @param array $data Rule attributes.
	 * @return string|false Rule ID on success, false on validation failure.
	 */
	public function save_rule( array $data ) {
		// Scalar fields must be scalars; reject malformed (e.g. array-style) input instead of guessing.
		foreach ( array( 'extension', 'id', 'size_value', 'size_unit', 'max_size_val', 'max_size_unit', 'max_size_bytes', 'max_width', 'max_height', 'resolution', 'description' ) as $scalar_key ) {
			if ( isset( $data[ $scalar_key ] ) && ! is_scalar( $data[ $scalar_key ] ) ) {
				return false;
			}
		}

		$extension = isset( $data['extension'] ) ? self::normalize_extension( $data['extension'] ) : '';
		if ( '' === $extension ) {
			return false;
		}

		$rules = $this->get_all();
		if ( isset( $rules[ $extension ] ) && empty( $data['allow_overwrite'] ) ) {
			// This extension already has a rule. Only that same rule may be saved onto it; anything else
			// (a new rule, or another rule being edited onto this extension) would silently replace it.
			$incoming_id = isset( $data['id'] ) ? sanitize_key( (string) $data['id'] ) : '';
			$owner_id    = isset( $rules[ $extension ]['id'] ) ? (string) $rules[ $extension ]['id'] : 'r_' . $extension;
			if ( '' === $incoming_id || $incoming_id !== $owner_id ) {
				return false;
			}
		}
		$rule_id = isset( $data['id'] ) && '' !== trim( $data['id'] ) ? sanitize_key( $data['id'] ) : 'rule_' . $extension;

		// Normalize aliases.
		$aliases = array();
		if ( ! empty( $data['aliases'] ) ) {
			if ( is_string( $data['aliases'] ) ) {
				$raw_aliases = explode( ',', $data['aliases'] );
			} else {
				$raw_aliases = (array) $data['aliases'];
			}
			foreach ( $raw_aliases as $raw_alias ) {
				$clean_alias = self::normalize_extension( $raw_alias );
				if ( '' !== $clean_alias && $clean_alias !== $extension ) {
					$aliases[] = $clean_alias;
				}
			}
			$aliases = array_values( array_unique( $aliases ) );
		} elseif ( ! isset( $data['aliases'] ) && isset( $rules[ $extension ]['aliases'] ) && is_array( $rules[ $extension ]['aliases'] ) ) {
			$aliases = $rules[ $extension ]['aliases'];
		}

		// An alias cannot be the primary extension of another rule.
		foreach ( $aliases as $i => $al ) {
			if ( isset( $rules[ $al ] ) && $al !== $extension ) {
				unset( $aliases[ $i ] );
			}
		}
		$aliases = array_values( $aliases );

		// Size handling: support bytes or value+unit.
		$is_blocked     = ! empty( $data['blocked'] ) || ! empty( $data['is_blocked'] );
		$max_size_bytes = 0;
		$val            = isset( $data['size_value'] ) ? $data['size_value'] : ( isset( $data['max_size_val'] ) ? $data['max_size_val'] : null );
		$unit           = isset( $data['size_unit'] ) ? $data['size_unit'] : ( isset( $data['max_size_unit'] ) ? $data['max_size_unit'] : null );

		if ( $is_blocked ) {
			$max_size_bytes = 0;
		} elseif ( null !== $val && null !== $unit ) {
			$max_size_bytes = Settings::convert_to_bytes( floatval( $val ), sanitize_text_field( $unit ) );
		} elseif ( isset( $data['max_size_bytes'] ) ) {
			$max_size_bytes = max( 0, (int) $data['max_size_bytes'] );
		}

		// A rule must either block the extension or set a size limit.
		if ( ! $is_blocked && $max_size_bytes <= 0 ) {
			return false;
		}

		// Sanity ceiling: 100 GB.
		$max_size_bytes = min( max( 0, (int) $max_size_bytes ), 100 * Settings::BYTES_PER_GB );

		// Optional image resolution limits in pixels (0 = no limit). Not used for blocked extensions.
		$max_width  = 0;
		$max_height = 0;
		if ( ! $is_blocked ) {
			$max_width  = isset( $data['max_width'] ) && '' !== trim( (string) $data['max_width'] ) ? (int) $data['max_width'] : 0;
			$max_height = isset( $data['max_height'] ) && '' !== trim( (string) $data['max_height'] ) ? (int) $data['max_height'] : 0;
			// A preset chosen from the dropdown ("1920x1080") overrides the custom width and height fields.
			if ( isset( $data['resolution'] ) ) {
				$choice = (string) $data['resolution'];
				if ( 'custom' !== $choice ) {
					$max_width  = 0;
					$max_height = 0;
					if ( isset( self::resolution_presets()[ $choice ] ) ) {
						list( $max_width, $max_height ) = array_map( 'intval', explode( 'x', $choice ) );
					}
				}
			}
			$max_width  = min( max( 0, $max_width ), 100000 );
			$max_height = min( max( 0, $max_height ), 100000 );
		}

		$clean_rule = array(
			'id'             => $rule_id,
			'extension'      => $extension,
			'aliases'        => $aliases,
			'max_size_bytes' => $max_size_bytes,
			'max_width'      => $max_width,
			'max_height'     => $max_height,
			'blocked'        => $is_blocked,
			'enabled'        => ! isset( $data['enabled'] ) || ( ! empty( $data['enabled'] ) && '0' !== (string) $data['enabled'] ),
			'description'    => isset( $data['description'] ) ? sanitize_text_field( $data['description'] ) : '',
		);

		// Check for any existing rule matching this extension or ID so the new rule cleanly overrides it.
		foreach ( $rules as $key => $existing ) {
			$norm_existing_ext = isset( $existing['extension'] ) ? self::normalize_extension( $existing['extension'] ) : '';
			$existing_id       = isset( $existing['id'] ) ? $existing['id'] : '';

			// If this entry matches the extension, the key, or the rule_id, remove the old record so it's overridden.
			if ( $norm_existing_ext === $extension || $key === $extension || ( '' !== $rule_id && $existing_id === $rule_id ) ) {
				if ( empty( $data['id'] ) && ! empty( $existing_id ) ) {
					$rule_id = $existing_id;
				}
				unset( $rules[ $key ] );
			} elseif ( ! empty( $existing['aliases'] ) && is_array( $existing['aliases'] ) ) {
				// Remove the extension and any newly declared aliases from other rules' aliases.
				$filtered_aliases = array();
				foreach ( $existing['aliases'] as $al ) {
					$norm_al = self::normalize_extension( $al );
					if ( $norm_al !== $extension && ! in_array( $norm_al, $aliases, true ) ) {
						$filtered_aliases[] = $norm_al;
					}
				}
				$rules[ $key ]['aliases'] = array_values( array_unique( $filtered_aliases ) );
			}
		}

		$clean_rule['id']    = $rule_id;
		$rules[ $extension ] = $clean_rule;
		update_option( self::OPTION_RULES, $rules, false );

		return $rule_id;
	}

	/**
	 * Delete a rule by ID or primary extension.
	 *
	 * @param string $rule_id_or_ext Identifier or extension.
	 * @return bool True if deleted.
	 */
	public function delete_rule( $rule_id_or_ext ) {
		$rules   = $this->get_all();
		$deleted = false;

		$target_ext = self::normalize_extension( $rule_id_or_ext );
		if ( isset( $rules[ $target_ext ] ) ) {
			unset( $rules[ $target_ext ] );
			$deleted = true;
		} else {
			foreach ( $rules as $key => $rule ) {
				if ( isset( $rule['id'] ) && $rule['id'] === $rule_id_or_ext ) {
					unset( $rules[ $key ] );
					$deleted = true;
					break;
				}
			}
		}

		if ( $deleted ) {
			update_option( self::OPTION_RULES, $rules, false );
		}
		return $deleted;
	}

	/**
	 * Toggle active status of a rule.
	 *
	 * @param string $rule_id Identifier.
	 * @param bool   $enabled Status.
	 * @return bool
	 */
	public function toggle_rule( $rule_id, $enabled ) {
		$rule = $this->get_by_id( $rule_id );
		if ( ! $rule ) {
			return false;
		}
		$rule['enabled'] = (bool) $enabled;
		return (bool) $this->save_rule( $rule );
	}

	/**
	 * Set block status on an extension.
	 *
	 * @param string $extension Extension.
	 * @param bool   $blocked   Block status.
	 * @return bool
	 */
	public function set_blocked( $extension, $blocked = true ) {
		$ext  = self::normalize_extension( $extension );
		$rule = $this->find_by_extension( $ext );
		if ( $rule ) {
			$rule['blocked'] = (bool) $blocked;
			return (bool) $this->save_rule( $rule );
		}
		// Create new blocked rule.
		return (bool) $this->save_rule(
			array(
				'extension'      => $ext,
				'blocked'        => (bool) $blocked,
				'enabled'        => true,
				'max_size_bytes' => 0,
				'description'    => __( 'Explicitly blocked extension', 'codecaste-media-and-safe-svg-file-upload-rules' ),
			)
		);
	}
}
