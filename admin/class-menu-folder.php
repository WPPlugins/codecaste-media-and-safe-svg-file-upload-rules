<?php
/**
 * CodeCaste Plugins Menu Folder Grouping
 *
 * Groups active CodeCaste plugins under a single "CodeCaste" parent menu
 * when more than one CodeCaste plugin is active and the option is enabled.
 *
 * @package GlobalUploadPolicyController\Admin
 */

namespace GlobalUploadPolicyController\Admin;

use GlobalUploadPolicyController\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class Menu_Folder
 */
class Menu_Folder {

	/**
	 * Parent menu slug for the grouped folder.
	 */
	const PARENT_SLUG = 'codecaste-plugins';

	/**
	 * Return all active plugins whose Author contains "CodeCaste" (case-insensitive).
	 *
	 * @return array<string, array{name:string, dir:string}>
	 */
	public static function get_active_codecaste_plugins() {
		if ( ! function_exists( 'get_plugins' ) || ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all_plugins = get_plugins();
		$matched     = array();

		foreach ( $all_plugins as $plugin_file => $plugin_data ) {
			if ( ! is_plugin_active( $plugin_file ) ) {
				continue;
			}

			$author = isset( $plugin_data['Author'] ) ? wp_strip_all_tags( (string) $plugin_data['Author'] ) : '';
			$norm   = str_replace( ' ', '', $author );
			if ( false === stripos( $norm, 'codecaste' ) ) {
				continue;
			}

			$dir = dirname( $plugin_file );
			$matched[ $plugin_file ] = array(
				'name' => isset( $plugin_data['Name'] ) ? (string) $plugin_data['Name'] : $plugin_file,
				'dir'  => ( '.' === $dir ) ? '' : $dir,
			);
		}

		return $matched;
	}

	/**
	 * Whether more than one active CodeCaste plugin is installed.
	 *
	 * @return bool
	 */
	public static function has_multiple_plugins() {
		return count( self::get_active_codecaste_plugins() ) > 1;
	}

	/**
	 * Group active CodeCaste top-level menus under a single "CodeCaste" menu folder.
	 *
	 * @return void
	 */
	public static function group_menus() {
		if ( Settings::get( 'ungroup_codecaste_menus', false ) ) {
			return;
		}

		$plugins = self::get_active_codecaste_plugins();
		if ( count( $plugins ) <= 1 ) {
			return;
		}

		global $menu, $submenu, $_parent_pages, $_registered_pages, $admin_page_hooks;

		if ( ! is_array( $menu ) ) {
			return;
		}

		$plugin_dirs = array();
		foreach ( $plugins as $info ) {
			if ( '' !== $info['dir'] ) {
				$plugin_dirs[] = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR . '/' . $info['dir'] ) );
			}
		}
		$plugin_dirs[] = trailingslashit( wp_normalize_path( GUPC_PLUGIN_DIR ) );
		$plugin_dirs   = array_values( array_unique( $plugin_dirs ) );

		$matched_keys = array();
		foreach ( $menu as $menu_key => $item ) {
			if ( empty( $item[2] ) ) {
				continue;
			}
			$slug = (string) $item[2];
			if ( 0 === strpos( $slug, 'separator' ) || self::PARENT_SLUG === $slug ) {
				continue;
			}

			if ( Admin::MENU_SLUG === $slug ) {
				$matched_keys[ $menu_key ] = $item;
			}
		}

		if ( empty( $matched_keys ) ) {
			return;
		}

		$parent_title = __( 'CodeCaste', 'codecaste-media-and-safe-svg-file-upload-rules' );
		if ( ! self::folder_exists() ) {
			add_menu_page(
				$parent_title,
				$parent_title,
				'read',
				self::PARENT_SLUG,
				'__return_empty_string',
				'dashicons-screenoptions',
				59
			);
		}

		$parent_hook_prefix = isset( $admin_page_hooks[ self::PARENT_SLUG ] ) ? $admin_page_hooks[ self::PARENT_SLUG ] : sanitize_title( $parent_title );

		foreach ( $matched_keys as $menu_key => $item ) {
			$orig_slug       = (string) $item[2];
			$orig_title      = (string) $item[0];
			$orig_cap        = ! empty( $item[1] ) ? (string) $item[1] : 'manage_options';
			$orig_page_title = ! empty( $item[3] ) ? (string) $item[3] : wp_strip_all_tags( $orig_title );

			unset( $menu[ $menu_key ] );

			if ( ! isset( $submenu[ self::PARENT_SLUG ] ) || ! is_array( $submenu[ self::PARENT_SLUG ] ) ) {
				$submenu[ self::PARENT_SLUG ] = array();
			}
			$submenu[ self::PARENT_SLUG ][] = array( $orig_title, $orig_cap, $orig_slug, $orig_page_title );

			if ( is_array( $_parent_pages ) ) {
				$_parent_pages[ $orig_slug ] = self::PARENT_SLUG;
			}

			$old_hook = 'toplevel_page_' . $orig_slug;
			$new_hook = $parent_hook_prefix . '_page_' . $orig_slug;

			if ( is_array( $_registered_pages ) ) {
				$_registered_pages[ $new_hook ] = true;
			}

			self::alias_hook( $old_hook, $new_hook );
			self::alias_hook( 'load-' . $old_hook, 'load-' . $new_hook );

			if ( isset( $submenu[ $orig_slug ] ) && is_array( $submenu[ $orig_slug ] ) ) {
				$old_sub_prefix = isset( $admin_page_hooks[ $orig_slug ] ) ? $admin_page_hooks[ $orig_slug ] : sanitize_title( $orig_title );
				foreach ( $submenu[ $orig_slug ] as $sub_item ) {
					if ( empty( $sub_item[2] ) || $sub_item[2] === $orig_slug ) {
						continue;
					}
					$sub_slug = (string) $sub_item[2];
					if ( is_array( $_parent_pages ) ) {
						$_parent_pages[ $sub_slug ] = self::PARENT_SLUG;
					}
					$old_sub_hook = $old_sub_prefix . '_page_' . $sub_slug;
					$new_sub_hook = $parent_hook_prefix . '_page_' . $sub_slug;
					if ( is_array( $_registered_pages ) ) {
						$_registered_pages[ $new_sub_hook ] = true;
					}
					self::alias_hook( $old_sub_hook, $new_sub_hook );
					self::alias_hook( 'load-' . $old_sub_hook, 'load-' . $new_sub_hook );
				}
			}
		}

		if ( isset( $submenu[ self::PARENT_SLUG ] ) && is_array( $submenu[ self::PARENT_SLUG ] ) ) {
			foreach ( $submenu[ self::PARENT_SLUG ] as $idx => $sub_item ) {
				if ( isset( $sub_item[2] ) && self::PARENT_SLUG === $sub_item[2] ) {
					unset( $submenu[ self::PARENT_SLUG ][ $idx ] );
				}
			}
			$submenu[ self::PARENT_SLUG ] = array_values( $submenu[ self::PARENT_SLUG ] );
		}

		add_filter( 'parent_file', array( __CLASS__, 'filter_parent_file' ), 999 );
	}

	/**
	 * Whether the shared CodeCaste folder was already created by another CodeCaste plugin.
	 * The folder icon and position are fixed, so they never change with the plugin count.
	 *
	 * @return bool
	 */
	private static function folder_exists() {
		global $menu;
		if ( is_array( $menu ) ) {
			foreach ( $menu as $item ) {
				if ( isset( $item[2] ) && self::PARENT_SLUG === $item[2] ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Keep the "CodeCaste" parent folder highlighted when visiting a grouped child screen.
	 *
	 * @param string $parent_file Current parent file.
	 * @return string
	 */
	public static function filter_parent_file( $parent_file ) {
		global $plugin_page, $submenu;
		if ( empty( $plugin_page ) || empty( $submenu[ self::PARENT_SLUG ] ) ) {
			return $parent_file;
		}
		foreach ( $submenu[ self::PARENT_SLUG ] as $sub_item ) {
			if ( isset( $sub_item[2] ) && $sub_item[2] === $plugin_page ) {
				return self::PARENT_SLUG;
			}
		}
		return $parent_file;
	}

	/**
	 * Copy registered callbacks from one hook name to another if needed.
	 *
	 * @param string $from_hook Source hook.
	 * @param string $to_hook   Target hook.
	 * @return void
	 */
	private static function alias_hook( $from_hook, $to_hook ) {
		global $wp_filter;
		if ( $from_hook === $to_hook || empty( $wp_filter[ $from_hook ] ) || ! empty( $wp_filter[ $to_hook ] ) ) {
			return;
		}
		$wp_filter[ $to_hook ] = $wp_filter[ $from_hook ];
	}

	/**
	 * Check whether a top-level menu slug was registered from one of the CodeCaste plugin directories.
	 *
	 * @param string   $slug        Menu slug.
	 * @param string[] $plugin_dirs Normalized plugin directory paths.
	 * @return bool
	 */
	private static function menu_belongs_to_dirs( $slug, array $plugin_dirs ) {
		global $wp_filter;

		$hook = 'toplevel_page_' . $slug;
		if ( empty( $wp_filter[ $hook ] ) || empty( $wp_filter[ $hook ]->callbacks ) ) {
			return false;
		}

		foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
			foreach ( $callbacks as $cb ) {
				$fn = isset( $cb['function'] ) ? $cb['function'] : null;
				if ( ! $fn ) {
					continue;
				}
				$file = '';
				try {
					if ( is_array( $fn ) && 2 === count( $fn ) ) {
						$ref  = new \ReflectionMethod( $fn[0], $fn[1] );
						$file = (string) $ref->getFileName();
					} elseif ( $fn instanceof \Closure || ( is_string( $fn ) && function_exists( $fn ) ) ) {
						$ref  = new \ReflectionFunction( $fn );
						$file = (string) $ref->getFileName();
					}
				} catch ( \ReflectionException $e ) {
					$file = '';
				}

				if ( '' === $file ) {
					continue;
				}
				$norm_file = wp_normalize_path( $file );
				foreach ( $plugin_dirs as $dir ) {
					if ( 0 === strpos( $norm_file, $dir ) ) {
						return true;
					}
				}
			}
		}

		return false;
	}
}
