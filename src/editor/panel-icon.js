/**
 * The mark on the titles of this plugin's own sidebar panels, so a user can
 * tell them from the panels WordPress adds. It is a small version of the
 * plugin icon on WordPress.org: a few tiles in the current colour, one of
 * them circled in the icon's red. The panel title already names the panel, so
 * screen readers skip the mark.
 *
 * PanelBody draws it at 20 px after the title, in its own icon colour. The
 * -3px top and bottom margins keep the title row as tall as a panel with no
 * icon: with core's -2px the row grows by half a pixel and the title moves.
 * Only the top and bottom change, so core's side margin still flips in a
 * right-to-left language.
 */
export const panelIcon = (
	<svg
		xmlns="http://www.w3.org/2000/svg"
		viewBox="0 0 24 24"
		fill="currentColor"
		aria-hidden="true"
		focusable="false"
		style={ { marginBlock: '-3px' } }
	>
		<rect x="2" y="2" width="8" height="9" rx="1.6" />
		<rect x="2" y="13" width="8" height="9" rx="1.6" />
		<rect x="13" y="2" width="9" height="5.5" rx="1.6" />
		<rect x="14" y="12.25" width="6" height="7.5" rx="1.4" />
		<ellipse
			cx="17"
			cy="16"
			rx="5"
			ry="6.1"
			transform="rotate(-8 17 16)"
			fill="none"
			stroke="#D7262E"
			strokeWidth="1.8"
		/>
	</svg>
);
