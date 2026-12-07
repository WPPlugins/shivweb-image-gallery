<?php
/**
 * WordPress's HTML tag processor, able to put markup around an element.
 *
 * @package ShivWeb\ImageGallery
 */

namespace ShivWeb\ImageGallery;

use WP_HTML_Tag_Processor;

defined( 'ABSPATH' ) || exit;

/**
 * The tag processor finds elements and changes their attributes, but cannot
 * add new tags. This class reads the byte offsets of tags the processor has
 * bookmarked, so new markup goes exactly around the element it found. The
 * offsets come from the processor's own parse, never from a pattern on the
 * HTML, so a quote or a > inside an attribute value cannot mislead it.
 */
final class Html_Editor extends WP_HTML_Tag_Processor {

	/**
	 * Applies the pending attribute changes and puts new markup around the
	 * HTML from the start of one bookmarked tag to the end of another.
	 *
	 * @param string $from   Bookmark of the first tag to wrap.
	 * @param string $to     Bookmark of the last tag to wrap. The same as $from for one tag.
	 * @param string $before Markup to put before it.
	 * @param string $after  Markup to put after it.
	 * @return string|null The whole updated HTML, or null when a bookmark is missing.
	 */
	public function wrap( $from, $to, $before, $after ) {
		$html = $this->get_updated_html();

		// The processor moves bookmarks along when it applies changes.
		if ( ! isset( $this->bookmarks[ $from ], $this->bookmarks[ $to ] ) ) {
			return null;
		}

		$start = $this->bookmarks[ $from ]->start;
		$end   = $this->bookmarks[ $to ]->start + $this->bookmarks[ $to ]->length;

		if ( $start < 0 || $end < $start || $end > strlen( $html ) ) {
			return null;
		}

		return substr( $html, 0, $start ) . $before . substr( $html, $start, $end - $start ) . $after . substr( $html, $end );
	}

	/**
	 * Applies the pending attribute changes and puts markup just after one
	 * bookmarked tag and just before another, so it wraps what lies between.
	 *
	 * @param string $first  Bookmark of the tag the new markup follows.
	 * @param string $second Bookmark of the tag the new markup closes before.
	 * @param string $before Markup to put after the first tag.
	 * @param string $after  Markup to put before the second tag.
	 * @return string|null The whole updated HTML, or null when a bookmark is missing.
	 */
	public function wrap_between( $first, $second, $before, $after ) {
		$html = $this->get_updated_html();

		if ( ! isset( $this->bookmarks[ $first ], $this->bookmarks[ $second ] ) ) {
			return null;
		}

		$start = $this->bookmarks[ $first ]->start + $this->bookmarks[ $first ]->length;
		$end   = $this->bookmarks[ $second ]->start;

		if ( $end < $start || $end > strlen( $html ) ) {
			return null;
		}

		return substr( $html, 0, $start ) . $before . substr( $html, $start, $end - $start ) . $after . substr( $html, $end );
	}

	/**
	 * Where the tag the processor is on starts, in bytes. Before any change
	 * this is its place in the HTML the processor was given.
	 *
	 * @return int|null Byte offset, or null when the processor is on no tag.
	 */
	public function tag_start() {
		if ( ! $this->set_bookmark( 'here' ) ) {
			return null;
		}

		$start = $this->bookmarks['here']->start;
		$this->release_bookmark( 'here' );

		return $start;
	}
}
