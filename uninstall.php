<?php
/**
 * Removes everything the plugin stored when it is deleted.
 *
 * @package ShivWeb\ImageGallery
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Options of each site. Nothing else is stored: no post meta, user meta,
// transients or scheduled events.
$shivweb_ig_options = array( 'shivweb_ig_settings', 'shivweb_ig_version', 'shivweb_ig_notice' );

// On a network every site has its own options. WordPress runs this file
// once, so it visits each site, all of them, not only the first 100.
$shivweb_ig_sites = is_multisite()
	? get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	)
	: array( 0 );

foreach ( $shivweb_ig_sites as $shivweb_ig_site ) {
	if ( $shivweb_ig_site ) {
		switch_to_blog( $shivweb_ig_site );
	}

	foreach ( $shivweb_ig_options as $shivweb_ig_option ) {
		delete_option( $shivweb_ig_option );
	}

	if ( $shivweb_ig_site ) {
		restore_current_blog();
	}
}
