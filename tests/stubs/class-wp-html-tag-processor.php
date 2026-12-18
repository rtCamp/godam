<?php
/**
 * WordPress HTML Tag Processor stub for GoDAM's standalone embed tests.
 *
 * @package GoDAM
 */

if ( ! class_exists( 'WP_HTML_Tag_Processor', false ) ) {

	/**
	 * Stand in for the core HTML API in the standalone embed tests.
	 * Handles only the tag and attribute operations those tests use.
	 */
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- WordPress test stub.
	class WP_HTML_Tag_Processor {

		private $document;
		private $html;
		private $tag;
		private $next_index = 0;

		/** Parse a fragment for attribute reads and writes. */
		public function __construct( $html ) {
			$this->html     = $html;
			$this->document = new DOMDocument();
			$this->document->loadHTML( '<body>' . $html . '</body>' );
		}

		/** Move to the next tag with the requested name. */
		public function next_tag( $name ) {
			$this->tag = $this->document->getElementsByTagName( strtolower( $name ) )->item( $this->next_index++ );
			return null !== $this->tag;
		}

		/** Return the current attribute value, if present. */
		public function get_attribute( $name ) {
			return $this->tag->hasAttribute( $name ) ? $this->tag->getAttribute( $name ) : null;
		}

		/** Set a string attribute on the current tag. */
		public function set_attribute( $name, $value ) {
			$this->tag->setAttribute( $name, $value );
		}

		/** Add a class if the tag does not have it. */
		public function add_class( $name ) {
			$classes = preg_split( '/\s+/', (string) $this->get_attribute( 'class' ), -1, PREG_SPLIT_NO_EMPTY );
			if ( ! in_array( $name, $classes, true ) ) {
				$classes[] = $name;
				$this->set_attribute( 'class', implode( ' ', $classes ) );
			}
		}

		/** Return the fragment without DOMDocument's surrounding document. */
		public function get_updated_html() {
			if ( 1 >= $this->next_index ) {
				return $this->html;
			}

			$html = '';
			foreach ( $this->document->getElementsByTagName( 'body' )->item( 0 )->childNodes as $node ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
				$html .= $this->document->saveHTML( $node );
			}
			return $html;
		}
	}
}
