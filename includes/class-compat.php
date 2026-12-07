<?php
/**
 * Integration with caching and optimization plugins.
 *
 * Every function and hook name here was checked against that plugin's
 * source. Each call is guarded, so nothing runs unless the plugin is active.
 *
 * @package ShivWeb\ImageGallery
 */

namespace ShivWeb\ImageGallery;

defined( 'ABSPATH' ) || exit;

/**
 * Cache purging and script exclusions.
 */
final class Compat {

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'update_option_' . Settings::OPTION, array( __CLASS__, 'purge_page_caches' ) );

		// The first save on a site with no stored settings adds the option
		// instead of updating it.
		add_action( 'add_option_' . Settings::OPTION, array( __CLASS__, 'purge_after_first_save' ) );

		// Delay JS features hold scripts back until the first interaction.
		// For us that first interaction is often a click on an image, which
		// would then open the image file instead of the lightbox, and a
		// carousel would show no arrows or dots and not slide by itself.
		// Both scripts are small and deferred, so they run normally.
		add_filter( 'rocket_delay_js_exclusions', array( __CLASS__, 'exclude_scripts' ) ); // WP Rocket.
		add_filter( 'litespeed_optm_js_defer_exc', array( __CLASS__, 'exclude_scripts' ) ); // LiteSpeed Cache.
		add_filter( 'litespeed_optm_gm_js_exc', array( __CLASS__, 'exclude_scripts' ) ); // LiteSpeed Cache, Guest Mode.
		add_filter( 'wphb_delay_js_exclusions', array( __CLASS__, 'exclude_scripts' ) ); // Hummingbird.
		add_filter( 'wpmeteor_exclude', array( __CLASS__, 'exclude_from_meteor' ), 10, 2 ); // WP Meteor.

		// The same for features that read the script tag, also after
		// another plugin renamed or moved the file.
		add_filter( 'wp_script_attributes', array( __CLASS__, 'mark_scripts' ) );

		// WP-Optimize's Minify prints scripts again under its own handle,
		// which would lose the marks, and its delay JavaScript reads only the
		// data-no-delay-js mark. Both files are already minified.
		add_filter( 'wp-optimize-minify-default-exclusions', array( __CLASS__, 'exclude_script_files' ) );

		// WP Rocket's CDN rewrites srcset, data-srcset and data-lazy-srcset.
		// The lightbox link carries its own data-swig-srcset when the page
		// shows a cropped size.
		add_filter( 'rocket_cdn_srcset_attributes', array( __CLASS__, 'cdn_srcset_attribute' ) );
	}

	/**
	 * Adds data-swig-srcset to the srcset attributes WP Rocket's CDN
	 * rewrites. WP Rocket joins the prefixes into its pattern.
	 *
	 * @param mixed $prefixes Attribute name prefixes before "srcset".
	 * @return array
	 */
	public static function cdn_srcset_attribute( $prefixes ) {
		$prefixes   = is_array( $prefixes ) ? $prefixes : array();
		$prefixes[] = 'data-swig-';

		return $prefixes;
	}

	/**
	 * The CDN address of a lightbox file. WP Rocket's CDN leaves the inline
	 * settings block alone, which holds these addresses, so they are passed
	 * through the filters WP Rocket gives the addresses of its own script
	 * and style files. Those put a file on the CDN only when the CDN is on
	 * for this page and the file is not excluded from it.
	 *
	 * @param string $url  File address.
	 * @param string $type 'js' or 'css'.
	 * @return string
	 */
	public static function cdn_url( $url, $type ) {
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP Rocket's own filters.
		if ( 'css' === $type ) {
			$cdn = has_filter( 'rocket_css_url' ) ? apply_filters( 'rocket_css_url', $url, $url ) : $url;
		} else {
			$cdn = has_filter( 'rocket_js_url' ) ? apply_filters( 'rocket_js_url', $url, $url ) : $url;
		}
		// phpcs:enable

		return is_string( $cdn ) && '' !== $cdn ? $cdn : $url;
	}

	/**
	 * The plugin's own script files, as paths that stay the same on any
	 * host: build/loader and build/carousel inside the plugin's folder.
	 *
	 * @return string[]
	 */
	private static function script_paths() {
		$folder = dirname( plugin_basename( SHIVWEB_IG_FILE ) );

		return array( $folder . '/build/loader', $folder . '/build/carousel' );
	}

	/**
	 * The ids WordPress gives the two script tags, also when the carousel
	 * prints as a script module. Minify plugins rename the file but keep
	 * the id.
	 *
	 * @return string[]
	 */
	private static function script_ids() {
		// A script module's tag gets -js-module instead of -js.
		return array( Assets::LOADER . '-js', Assets::CAROUSEL . '-js', Assets::CAROUSEL . '-js-module' );
	}

	/**
	 * Adds the loader and carousel to a delay JS exclusion list. WP Rocket
	 * and Hummingbird match each entry as a pattern against the whole
	 * script tag, so the ids also find a renamed file. LiteSpeed Cache
	 * matches plain text against the src, and data-no-defer covers a
	 * renamed file there.
	 *
	 * @param mixed $excluded Existing entries.
	 * @return array
	 */
	public static function exclude_scripts( $excluded ) {
		$excluded = is_array( $excluded ) ? $excluded : array();

		return array_merge( $excluded, self::script_paths(), self::script_ids() );
	}

	/**
	 * Adds the loader and carousel files to a list matched as text against
	 * the script's address, such as WP-Optimize's minify exclusions.
	 *
	 * @param mixed $excluded Existing entries.
	 * @return array
	 */
	public static function exclude_script_files( $excluded ) {
		$excluded = is_array( $excluded ) ? $excluded : array();

		return array_merge( $excluded, self::script_paths() );
	}

	/**
	 * WP Meteor asks about each script by its id, then by its src.
	 *
	 * @param mixed $exclude Earlier answer.
	 * @param mixed $content Script id, src or inline text.
	 * @return mixed
	 */
	public static function exclude_from_meteor( $exclude, $content ) {
		if ( $exclude || ! is_string( $content ) ) {
			return $exclude;
		}

		if ( in_array( $content, self::script_ids(), true ) ) {
			return true;
		}

		foreach ( self::script_paths() as $path ) {
			if ( false !== strpos( $content, $path ) ) {
				return true;
			}
		}

		return $exclude;
	}

	/**
	 * Marks the loader and carousel tags so optimizers leave them alone:
	 * data-no-defer for LiteSpeed Cache, in every mode and also when the
	 * file was renamed by a minify plugin, data-no-delay-js for
	 * WP-Optimize's delay JavaScript, and data-cfasync="false" for
	 * Cloudflare Rocket Loader, which also keeps them out of the files that
	 * Autoptimize and LiteSpeed Cache combine. Cloudflare needs that one
	 * before src; WordPress writes script attributes in name order, so it
	 * is.
	 *
	 * @param mixed $attributes Script tag attributes.
	 * @return mixed
	 */
	public static function mark_scripts( $attributes ) {
		if (
			is_array( $attributes ) &&
			isset( $attributes['id'] ) &&
			in_array( $attributes['id'], self::script_ids(), true )
		) {
			$attributes = array(
				'data-cfasync'     => 'false',
				'data-no-defer'    => '1',
				'data-no-delay-js' => '1',
			) + $attributes;
		}

		return $attributes;
	}

	/**
	 * Clears page caches when a save stores the settings for the first
	 * time. Settings::maybe_upgrade() also adds the option, but only with
	 * the defaults the pages already show.
	 */
	public static function purge_after_first_save() {
		if ( ! Settings::is_storing_defaults() ) {
			self::purge_page_caches();
		}
	}

	/**
	 * Clears full page caches after our settings change, because settings
	 * such as the site wide lightbox change the HTML of every page.
	 * WordPress only fires the update hook when the stored value really
	 * changed. Only page caches: the settings change no database, object
	 * or minify cache. Every name here was checked in that plugin's
	 * current source in November 2026.
	 */
	public static function purge_page_caches() {
		// WP Rocket.
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}

		// W3 Total Cache. w3tc_flush_all() would also empty the database,
		// object and minify caches.
		if ( function_exists( 'w3tc_flush_posts' ) ) {
			w3tc_flush_posts();
		}

		// WP Super Cache. With no site it clears every site of a network.
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache( is_multisite() ? get_current_blog_id() : 0 );
		}

		// SiteGround Speed Optimizer.
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}

		// WP-Optimize. wpo_cache_flush() would also empty the object cache,
		// so it is only the fallback.
		$optimize = function_exists( 'WP_Optimize' ) ? WP_Optimize() : null;

		if ( is_object( $optimize ) && method_exists( $optimize, 'get_page_cache' ) ) {
			$page_cache = $optimize->get_page_cache();

			if ( is_object( $page_cache ) && method_exists( $page_cache, 'purge' ) ) {
				$page_cache->purge();
			}
		} elseif ( function_exists( 'wpo_cache_flush' ) ) {
			wpo_cache_flush();
		}

		// WP Fastest Cache. The function honours the site owner's
		// WPFC_DISABLE_HOOK_CLEAR_ALL_CACHE; it fires the action itself.
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache();
		}

		// These plugins listen for their own action. Firing an action
		// nobody listens to does nothing.
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public purge actions of other plugins.
		do_action( 'litespeed_purge', '*' );                // LiteSpeed Cache, its page cache only.
		do_action( 'cache_enabler_clear_site_cache' );      // Cache Enabler, this site only.
		do_action( 'breeze_clear_all_cache' );              // Breeze. Its only public purge, also clears its minify and object cache.
		do_action( 'rt_nginx_helper_purge_all' );           // Nginx Helper.
		do_action( 'wphb_clear_page_cache' );               // Hummingbird.
		// phpcs:enable
	}
}
