<?php
/**
 * Settings screen under Settings, ShivWeb Image Gallery.
 *
 * @package ShivWeb\ImageGallery
 */

namespace ShivWeb\ImageGallery;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the settings form from the settings schema with the core
 * Settings API, which handles the nonce, the capability check and saving.
 */
final class Admin {

	const PAGE = 'shivweb-image-gallery';

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'add_fields' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SHIVWEB_IG_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_notices', array( __CLASS__, 'welcome_notice' ) );
	}

	/**
	 * The one notice after activation: the lightbox is now on for every
	 * image, and where to switch it off. Shown once per site, to the first
	 * person who can change the settings and opens the Dashboard or the
	 * Plugins screen, and never again.
	 */
	public static function welcome_notice() {
		if ( 1 !== (int) get_option( Settings::NOTICE_OPTION ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = get_current_screen();
		$id     = $screen ? $screen->id : '';

		// Many screens hide notices, such as the editors and core's About
		// pages, so it waits for a screen that shows them. Someone already
		// on the settings page needs no pointer to it.
		if ( ! in_array( $id, array( 'dashboard', 'plugins', 'settings_page_' . self::PAGE ), true ) ) {
			return;
		}

		update_option( Settings::NOTICE_OPTION, 0 );

		// Settings stored before the plugin set the site up, by an import or
		// WP-CLI, may have the site wide lightbox off already.
		if ( 'settings_page_' . self::PAGE === $id || empty( Settings::get( 'lightbox' )['sitewide'] ) ) {
			return;
		}

		wp_admin_notice(
			sprintf(
				/* translators: %s: Link to the plugin's settings page. */
				esc_html__( 'ShivWeb Image Gallery is active, and the lightbox is now on for every image in your posts and pages. You can switch it off in %s.', 'shivweb-image-gallery' ),
				sprintf(
					'<a href="%s">%s</a>',
					esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ),
					/* translators: Where the settings page is in the admin menu: the Settings menu, then the plugin's page. */
					esc_html__( 'Settings > ShivWeb Image Gallery', 'shivweb-image-gallery' )
				)
			),
			array(
				'type'        => 'info',
				'dismissible' => true,
			)
		);
	}

	/**
	 * Adds the page under Settings.
	 */
	public static function add_page() {
		add_options_page(
			__( 'ShivWeb Image Gallery', 'shivweb-image-gallery' ),
			__( 'ShivWeb Image Gallery', 'shivweb-image-gallery' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Adds a Settings link to the plugin row on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ),
				esc_html__( 'Settings', 'shivweb-image-gallery' )
			)
		);

		return $links;
	}

	/**
	 * Labels and help text for every setting, grouped like the schema.
	 *
	 * @return array
	 */
	private static function fields() {
		return array(
			'lightbox' => array(
				'title'  => __( 'Lightbox', 'shivweb-image-gallery' ),
				'fields' => array(
					'sitewide'        => array(
						__( 'Open every image in the lightbox', 'shivweb-image-gallery' ),
						__( 'On by default. Every Image and Gallery block on the site opens in the lightbox, including old posts. Left alone: images that link to a page or open their file in a new tab, images not from the media library, images whose shorter side is under 150 pixels, images in the header, footer and widget areas, and blocks switched off in their own Lightbox panel.', 'shivweb-image-gallery' ),
					),
					'animation'       => array(
						__( 'Opening animation', 'shivweb-image-gallery' ),
						__( 'Devices set to reduce motion always get a simple fade.', 'shivweb-image-gallery' ),
						array(
							'zoom' => __( 'Zoom from the image', 'shivweb-image-gallery' ),
							'fade' => _x( 'Fade', 'lightbox opening animation', 'shivweb-image-gallery' ),
							'none' => _x( 'None', 'lightbox opening animation', 'shivweb-image-gallery' ),
						),
					),
					'overlay_color'   => array( __( 'Background color', 'shivweb-image-gallery' ), '' ),
					'overlay_opacity' => array( __( 'Background opacity', 'shivweb-image-gallery' ), __( 'From 0 for see through to 100 for solid.', 'shivweb-image-gallery' ) ),
					'captions'        => array( __( 'Show captions in the lightbox', 'shivweb-image-gallery' ), '' ),
					'counter'         => array( __( 'Show the image counter in galleries', 'shivweb-image-gallery' ), '' ),
					'loop'            => array( __( 'Go back to the first image after the last', 'shivweb-image-gallery' ), '' ),
					'zoom'            => array( __( 'Allow zooming in', 'shivweb-image-gallery' ), __( 'Pinch, double tap, click or the zoom button. Every image can zoom to twice its size.', 'shivweb-image-gallery' ) ),
					'fullscreen'      => array( __( 'Show the full screen button', 'shivweb-image-gallery' ), __( 'Hidden on browsers without full screen support, such as Safari on iPhone.', 'shivweb-image-gallery' ) ),
					'download'        => array( __( 'Show the download button', 'shivweb-image-gallery' ), '' ),
					'thumbnails'      => array( __( 'Show thumbnails in galleries', 'shivweb-image-gallery' ), '' ),
					'slideshow'       => array( __( 'Show the slideshow button in galleries', 'shivweb-image-gallery' ), '' ),
					'slideshow_delay' => array( __( 'Seconds per slide in the slideshow', 'shivweb-image-gallery' ), '' ),
					'deep_link'       => array(
						__( 'Give every image its own link', 'shivweb-image-gallery' ),
						__( 'Adds #swig- and the image ID to the address while an image is open, so visitors can share a link that opens that image. Images added from a web address have no ID and get no link.', 'shivweb-image-gallery' ),
					),
				),
			),
			'gallery'  => array(
				'title'  => __( 'Gallery defaults', 'shivweb-image-gallery' ),
				'intro'  => __( 'Used by every Gallery block that has no setting of its own in its Layout panel.', 'shivweb-image-gallery' ),
				'fields' => array(
					'hover_effect'         => array(
						__( 'Hover effect', 'shivweb-image-gallery' ),
						'',
						array(
							'none' => _x( 'None', 'gallery hover effect', 'shivweb-image-gallery' ),
							'zoom' => _x( 'Zoom', 'gallery hover effect', 'shivweb-image-gallery' ),
							'fade' => _x( 'Fade', 'gallery hover effect', 'shivweb-image-gallery' ),
						),
					),
					'caption_style'        => array(
						__( 'Captions', 'shivweb-image-gallery' ),
						__( 'Masonry, justified rows and carousel always show captions on the image.', 'shivweb-image-gallery' ),
						array(
							'overlay' => __( 'On the image, faded', 'shivweb-image-gallery' ),
							'bar'     => __( 'On the image, dark bar', 'shivweb-image-gallery' ),
							'below'   => __( 'Below the image', 'shivweb-image-gallery' ),
						),
					),
					'caption_visibility'   => array(
						__( 'When to show captions', 'shivweb-image-gallery' ),
						__( 'Touch screens have no hover, so they always show captions.', 'shivweb-image-gallery' ),
						array(
							'always'        => __( 'Always', 'shivweb-image-gallery' ),
							'hover'         => __( 'On hover', 'shivweb-image-gallery' ),
							'hide-on-hover' => __( 'Hide on hover', 'shivweb-image-gallery' ),
						),
					),
					'justified_row_height' => array( __( 'Justified row height in pixels', 'shivweb-image-gallery' ), __( 'Phones use 60% of this height.', 'shivweb-image-gallery' ) ),
				),
			),
		);
	}

	/**
	 * Registers one section per group and one field per setting.
	 */
	public static function add_fields() {
		$schema = Settings::schema();

		foreach ( self::fields() as $group => $section ) {
			$intro = isset( $section['intro'] ) ? $section['intro'] : '';

			add_settings_section(
				'shivweb_ig_' . $group,
				$section['title'],
				static function () use ( $intro ) {
					if ( $intro ) {
						printf( '<p>%s</p>', esc_html( $intro ) );
					}
				},
				self::PAGE
			);

			foreach ( $section['fields'] as $key => $field ) {
				$id = 'shivweb-ig-' . $group . '-' . str_replace( '_', '-', $key );

				add_settings_field(
					$id,
					$field[0],
					array( __CLASS__, 'render_field' ),
					self::PAGE,
					'shivweb_ig_' . $group,
					array(
						'label_for' => $id,
						'group'     => $group,
						'key'       => $key,
						'help'      => $field[1],
						'choices'   => isset( $field[2] ) ? $field[2] : array(),
						'schema'    => $schema[ $group ][ $key ],
					)
				);
			}
		}
	}

	/**
	 * Prints one control, chosen by the setting's type.
	 *
	 * @param array $args Field arguments from add_fields().
	 */
	public static function render_field( $args ) {
		$value  = Settings::get( $args['group'] )[ $args['key'] ];
		$name   = Settings::OPTION . '[' . $args['group'] . '][' . $args['key'] . ']';
		$id     = $args['label_for'];
		$help   = $args['help'] ? $id . '-help' : '';
		$schema = $args['schema'];

		switch ( $schema['type'] ) {
			case 'bool':
				// The hidden field sends 0 when the box is unchecked, so a
				// setting that defaults to on can be switched off.
				printf(
					'<input type="hidden" name="%1$s" value="0"><input type="checkbox" id="%2$s" name="%1$s" value="1" %3$s %4$s>',
					esc_attr( $name ),
					esc_attr( $id ),
					checked( $value, true, false ),
					$help ? 'aria-describedby="' . esc_attr( $help ) . '"' : ''
				);
				break;

			case 'enum':
				printf( '<select id="%s" name="%s" %s>', esc_attr( $id ), esc_attr( $name ), $help ? 'aria-describedby="' . esc_attr( $help ) . '"' : '' );

				foreach ( $schema['choices'] as $choice ) {
					printf(
						'<option value="%s" %s>%s</option>',
						esc_attr( $choice ),
						selected( $value, $choice, false ),
						esc_html( isset( $args['choices'][ $choice ] ) ? $args['choices'][ $choice ] : $choice )
					);
				}

				echo '</select>';
				break;

			case 'color':
				printf(
					'<input type="color" id="%s" name="%s" value="%s">',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $value )
				);
				break;

			case 'int':
				printf(
					'<input type="number" class="small-text" id="%s" name="%s" value="%d" min="%d" max="%d" step="1" %s>',
					esc_attr( $id ),
					esc_attr( $name ),
					(int) $value,
					(int) $schema['min'],
					(int) $schema['max'],
					$help ? 'aria-describedby="' . esc_attr( $help ) . '"' : ''
				);
				break;
		}

		if ( $help ) {
			printf( '<p class="description" id="%s">%s</p>', esc_attr( $help ), esc_html( $args['help'] ) );
		}
	}

	/**
	 * Prints the settings page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<div class="notice notice-info inline">
				<p>
					<?php esc_html_e( 'To use the lightbox or a layout on one block, select the Image or Gallery block in the editor and open the Settings tab, the gear icon, in the block sidebar. The Lightbox and Layout panels are there. The settings below are the defaults for the whole site.', 'shivweb-image-gallery' ); ?>
				</p>
			</div>

			<form action="options.php" method="post">
				<?php
				settings_fields( 'shivweb_ig' );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}
}
