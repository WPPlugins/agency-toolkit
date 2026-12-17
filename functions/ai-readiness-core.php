<?php
/**
 * AI readiness: what would be published, and why not.
 *
 * Always loaded, because the settings REST route (functions/settings-rest.php) has
 * to answer "what would this site publish?" while the feature is still off. It
 * registers no front-end hook: a site with the setting off is untouched. The hooks
 * that publish anything are in functions/ai-readiness.php, which main.php includes
 * only while the setting is on.
 *
 * Three things can be published, all from what the site already makes public:
 *
 * 1. A Content-Signal line in the robots.txt WordPress builds, saying search engines
 *    and AI answer tools may use the site. Nothing is said about AI training.
 * 2. /llms.txt, a short guide to the site for AI assistants.
 * 3. The business's name, home page and logo as structured data on the front page.
 *
 * Another tool's output is never changed or removed. Where one of these is already
 * published by something else, this stands down and says so.
 *
 * Written for PHP 7.2.
 *
 * @package Agency_Toolkit
 */

// Standard WP check if direct.
defined( 'ABSPATH' ) || exit;

/*
 * ---------------------------------------------------------------------------
 * robots.txt
 * ---------------------------------------------------------------------------
 */

/**
 * The lines added to robots.txt.
 *
 * A new "User-agent: *" group at the END of the file. Crawlers that follow RFC 9309
 * merge it with any other "*" group, and the ones that read only the first "*" group
 * still read the site's own rules. It opens with a newline because another plugin
 * may have trimmed the one before it.
 *
 * The empty Disallow blocks nothing. It closes the group: Google ignores the
 * Content-Signal line, so without it a group the host or another plugin adds below
 * ("User-agent: AhrefsBot", "Disallow: /") would join this one and keep everybody out.
 *
 * @return string
 */
function inspry_toolkit_ai_robots_block() {
	return "\n# Search engines and AI answer tools may use this site.\nUser-agent: *\nContent-Signal: search=yes, ai-input=yes\nDisallow:\n";
}

/**
 * Read a robots.txt text into groups and Content-Signal lines, as RFC 9309 describes
 * it: consecutive User-agent lines open one group, only Allow and Disallow end that
 * run (Google ignores any other line there), and everything after a # is a comment.
 *
 * Forgiving in the ways Google's own reader is, so a carelessly written file that keeps
 * crawlers out is not taken for an open one: "User agent", a missing colon ("Disallow /"),
 * the usual misspellings of disallow and a byte order mark. Inspry's weekly check reads
 * the live file by the same rules; change both together.
 *
 * A group's rules are stored once, however many crawlers it names: a long blocklist
 * copied to each of them ran a site out of memory.
 *
 * @param string $text A robots.txt body.
 * @return array array( 'groups' => list of rule lists, each rule array( key, value ),
 *                      'agents' => crawler => array( group number => true ),
 *                      'signals' => list of crawler lists )
 */
function inspry_toolkit_ai_robots_parse( $text ) {
	$names     = array();
	$in_agents = false;
	$groups    = array();
	$agents    = array();
	$signals   = array();
	$text      = (string) $text;

	while ( "\xEF\xBB\xBF" === substr( $text, 0, 3 ) ) {
		$text = (string) substr( $text, 3 );
	}

	foreach ( explode( "\n", str_replace( array( "\r\n", "\r" ), "\n", $text ) ) as $line ) {
		$hash  = strpos( $line, '#' );
		$line  = trim( false === $hash ? $line : substr( $line, 0, $hash ) );
		$parts = false === strpos( $line, ':' ) ? preg_split( '/\s+/', $line, 2 ) : explode( ':', $line, 2 );

		// A stray word is not a rule, and does not end a run of User-agent lines.
		if ( 2 !== count( $parts ) || '' === trim( $parts[0] ) ) {
			continue;
		}

		$key   = preg_replace( '/[\s_]+/', '-', strtolower( trim( $parts[0] ) ) );
		$value = trim( $parts[1] );

		if ( 'useragent' === $key ) {
			$key = 'user-agent';
		} elseif ( in_array( $key, array( 'dissallow', 'dissalow', 'disalow', 'diasllow', 'disallaw' ), true ) ) {
			$key = 'disallow';
		}

		if ( 'user-agent' === $key ) {
			if ( ! $in_agents ) {
				$names    = array();
				$groups[] = array();
			}

			// The name alone, without a version or a note after it. "*bot" names no crawler.
			$parts     = preg_split( '#[/\s*]#', $value, 2 );
			$agent     = preg_match( '/^\*(?:\s|$)/', $value ) ? '*' : strtolower( $parts[0] );
			$in_agents = true;

			// A group without a single rule is still that crawler's own group.
			if ( '' !== $agent ) {
				$names[ $agent ]                          = $agent;
				$agents[ $agent ][ count( $groups ) - 1 ] = true;
			}
			continue;
		}

		if ( 'content-signal' === $key ) {
			$signals[] = $names;
		} elseif ( 'allow' === $key || 'disallow' === $key ) {
			$in_agents = false;

			if ( $names ) {
				$groups[ count( $groups ) - 1 ][] = array( $key, $value );
			}
		}
	}

	return array(
		'groups'  => $groups,
		'agents'  => $agents,
		'signals' => $signals,
	);
}

/**
 * Whether a robots.txt text already publishes a Content-Signal, and for whom.
 *
 * - 'all':    in a group that applies to every crawler, or before any group.
 * - 'scoped': only in groups for named crawlers. It may be an opt-out for an AI
 *             crawler or a line about Googlebot; a person decides.
 * - '':       none.
 *
 * @param string $text A robots.txt body.
 * @return string 'all', 'scoped' or ''.
 */
function inspry_toolkit_ai_robots_signal( $text ) {
	$parsed = inspry_toolkit_ai_robots_parse( $text );

	foreach ( $parsed['signals'] as $names ) {
		if ( ! $names || isset( $names['*'] ) ) {
			return 'all';
		}
	}

	return $parsed['signals'] ? 'scoped' : '';
}

/**
 * Whether a set of rules keeps a crawler off the site, judged on its home page as RFC
 * 9309 says: the longest matching rule wins, and Allow wins a tie.
 *
 * A pattern matches "/" when, without its wildcards and a closing $, it is "/" or
 * nothing at all. An empty pattern matches nothing: an empty Disallow allows everything.
 *
 * @param array[] $rules List of array( 'allow'|'disallow', pattern ).
 * @return bool
 */
function inspry_toolkit_ai_robots_blocks_root( $rules ) {
	$length = -1;
	$block  = false;

	foreach ( $rules as $rule ) {
		$pattern = $rule[1];
		$literal = '$' === substr( $pattern, -1 ) ? substr( $pattern, 0, -1 ) : $pattern;

		if ( '' === (string) $literal || ! in_array( str_replace( '*', '', $literal ), array( '', '/' ), true ) ) {
			continue;
		}

		$is_block = 'disallow' === $rule[0];

		if ( strlen( $pattern ) > $length ) {
			$length = strlen( $pattern );
			$block  = $is_block;
		} elseif ( strlen( $pattern ) === $length && ! $is_block ) {
			$block = false;
		}
	}

	return $block;
}

/**
 * Whether a robots.txt text keeps an AI answer tool off the site. "AI answer tools may
 * use this site" next to that would contradict it.
 *
 * A crawler obeys its own group when it has one, else the "*" group, so a block on
 * everyone counts too unless every tool here is let in by name.
 *
 * Only the crawlers that index pages for answers are listed. Blocking the ones that
 * collect training data (GPTBot, ClaudeBot, CCBot and others) is a choice about
 * training, and the lines added here say nothing about training. The ones that fetch a
 * page because a person asked for it (ChatGPT-User, Perplexity-User) may ignore
 * robots.txt altogether, so a line about them says little either way.
 *
 * @param string $text A robots.txt body.
 * @return bool
 */
function inspry_toolkit_ai_robots_blocks_answers( $text ) {
	$answer = array( 'oai-searchbot', 'claude-searchbot', 'claude-user', 'perplexitybot', 'meta-webindexer', 'duckassistbot', 'mistralai-user' );
	$parsed = inspry_toolkit_ai_robots_parse( $text );

	foreach ( $answer as $agent ) {
		$name = isset( $parsed['agents'][ $agent ] ) ? $agent : '*';

		if ( ! isset( $parsed['agents'][ $name ] ) ) {
			continue;
		}

		// A crawler named in several groups obeys all of them together.
		$rules = call_user_func_array( 'array_merge', array_values( array_intersect_key( $parsed['groups'], $parsed['agents'][ $name ] ) ) );

		if ( inspry_toolkit_ai_robots_blocks_root( $rules ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Why the robots.txt lines are not added to a given text, or '' to add them.
 *
 * The live request and the preview both ask this one function, with the same input:
 * what other plugins echoed on `do_robotstxt`, then the text the `robots_txt` filter
 * carries. Lines a CDN or the host adds on the way out are not in it, and PHP cannot
 * see them (Cloudflare's managed robots.txt, for one): compare with the live file.
 *
 * @param string|null $echoed What plugins echoed, or null when it could not be read.
 * @param string      $output The filtered robots.txt text.
 * @return string
 */
function inspry_toolkit_ai_robots_stand_down( $echoed, $output ) {
	if ( null === $echoed ) {
		return 'capture_failed';
	}

	// A plugin may echo its last line without ending it; core's text then follows on
	// the same line in the live file too, so the two are joined exactly as they are.
	$text   = $echoed . $output;
	$signal = inspry_toolkit_ai_robots_signal( $text );

	if ( 'all' === $signal ) {
		return 'existing_signal';
	}

	if ( 'scoped' === $signal ) {
		return 'existing_signal_scoped';
	}

	return inspry_toolkit_ai_robots_blocks_answers( $text ) ? 'existing_block' : '';
}

/**
 * The directory the site's root URL is served from.
 *
 * Core's get_home_path() is for wp-admin requests (it reads the running script's
 * path) and returns "/" from the REST route on a site whose WordPress is in its own
 * directory, so the same idea is applied to ABSPATH here: when the WordPress address
 * ends in a path the site address does not have, that path is taken off.
 *
 * @param string $abspath  ABSPATH.
 * @param string $home     home_url().
 * @param string $site_url site_url().
 * @return string With a trailing slash.
 */
function inspry_toolkit_ai_web_root( $abspath, $home, $site_url ) {
	$root      = rtrim( str_replace( '\\', '/', (string) $abspath ), '/' ) . '/';
	$home_path = trim( (string) wp_parse_url( $home, PHP_URL_PATH ), '/' );
	$site_path = trim( (string) wp_parse_url( $site_url, PHP_URL_PATH ), '/' );

	if ( '' === $site_path || $site_path === $home_path ) {
		return $root;
	}

	$extra = '' === $home_path ? $site_path : ( 0 === strpos( $site_path, $home_path . '/' ) ? substr( $site_path, strlen( $home_path ) + 1 ) : '' );
	$tail  = '/' . $extra . '/';

	if ( '' !== $extra && substr( $root, -strlen( $tail ) ) === $tail ) {
		return substr( $root, 0, -strlen( $tail ) + 1 );
	}

	return $root;
}

/**
 * Whether a file of this name sits in the web root, where the web server answers
 * with it and WordPress never runs.
 *
 * @param string $name File name, for example robots.txt.
 * @return bool
 */
function inspry_toolkit_ai_physical_file( $name ) {
	$root = inspry_toolkit_ai_web_root( ABSPATH, home_url(), site_url() );

	return @is_file( $root . $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir may forbid looking; that is a "no".
}

/*
 * ---------------------------------------------------------------------------
 * When nothing at all is published
 * ---------------------------------------------------------------------------
 */

/**
 * Why this site publishes none of it, or ''.
 *
 * - not_public:     "Discourage search engines" is on, or a maintenance or coming-soon
 *                   screen covers the site.
 * - not_live:       a staging copy or a temporary address (functions/staging-detection.php).
 * - not_applicable: the site lives in a subdirectory (example.com/blog). Crawlers read
 *                   robots.txt and llms.txt only at the root, which is not this site's.
 *
 * @return string
 */
function inspry_toolkit_ai_site_stand_down() {
	if ( '1' !== (string) get_option( 'blog_public' ) ) {
		return 'not_public';
	}

	if ( inspry_toolkit_settings_is_on( get_option( 'inspry_toolkit_maintenance_mode' ) ) ) {
		return 'not_public';
	}

	// WooCommerce's own "coming soon" for the whole site (not only its store pages).
	if ( class_exists( 'WooCommerce' ) && 'yes' === get_option( 'woocommerce_coming_soon' ) && 'yes' !== get_option( 'woocommerce_store_pages_only' ) ) {
		return 'not_public';
	}

	if ( inspry_toolkit_is_not_live() ) {
		return 'not_live';
	}

	return '' !== trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' ) ? 'not_applicable' : '';
}

/**
 * Whether the web server hands WordPress an address like /robots.txt or /llms.txt at
 * all. With plain permalinks it does not.
 *
 * @return bool
 */
function inspry_toolkit_ai_root_addresses_work() {
	global $wp_rewrite;

	return $wp_rewrite instanceof WP_Rewrite && $wp_rewrite->using_permalinks();
}

/*
 * ---------------------------------------------------------------------------
 * llms.txt
 * ---------------------------------------------------------------------------
 */

/**
 * One plain line: no tags, no entities, no line breaks.
 *
 * Entities are decoded AFTER the tags are stripped, so "&lt;b&gt;" in a title comes
 * out as the text the title shows and is never re-read as markup.
 *
 * @param mixed $value Text.
 * @return string
 */
function inspry_toolkit_ai_plain_line( $value ) {
	if ( ! is_scalar( $value ) ) {
		return '';
	}

	$text  = html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES, 'UTF-8' );
	$clean = preg_replace( '/[\s\x{00A0}\x{2028}\x{2029}]+/u', ' ', $text );

	return trim( null === $clean ? preg_replace( '/\s+/', ' ', $text ) : $clean );
}

/**
 * The llms.txt body. Pure: everything in it is passed in.
 *
 * @param string  $name     Site name.
 * @param string  $summary  One-line summary, or ''.
 * @param array[] $sections Heading => list of array( 'title' => string, 'url' => string ).
 * @return string
 */
function inspry_toolkit_ai_llms_body( $name, $summary, $sections ) {
	$name    = inspry_toolkit_ai_plain_line( $name );
	$summary = inspry_toolkit_ai_plain_line( $summary );
	$out     = '# ' . ( '' !== $name ? $name : 'Website' ) . "\n";

	if ( '' !== $summary ) {
		$out .= "\n> " . $summary . "\n";
	}

	foreach ( $sections as $heading => $entries ) {
		$lines = array();
		$seen  = array();

		foreach ( is_array( $entries ) ? $entries : array() as $entry ) {
			// A site's own filter can put anything here.
			if ( ! is_array( $entry ) || ! isset( $entry['url'], $entry['title'] ) || ! is_string( $entry['url'] ) ) {
				continue;
			}

			$url   = esc_url_raw( $entry['url'] );
			$title = inspry_toolkit_ai_plain_line( $entry['title'] );

			if ( '' === $url || '' === $title || isset( $seen[ $url ] ) ) {
				continue;
			}

			$seen[ $url ] = true;
			// Brackets would end the link text, and parentheses the link address.
			$title   = strtr( $title, array( '[' => '(', ']' => ')' ) );
			$url     = strtr( $url, array( '(' => '%28', ')' => '%29', ' ' => '%20' ) );
			$lines[] = '- [' . $title . '](' . $url . ')';
		}

		if ( $lines ) {
			$out .= "\n## " . $heading . "\n\n" . implode( "\n", $lines ) . "\n";
		}
	}

	return $out;
}

/**
 * The active plugins' folder names, network-active ones included.
 *
 * @return string[]
 */
function inspry_toolkit_ai_active_plugin_folders() {
	$files = (array) get_option( 'active_plugins', array() );

	if ( is_multisite() ) {
		$files = array_merge( $files, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}

	$folders = array();

	foreach ( $files as $file ) {
		if ( is_string( $file ) && '' !== $file ) {
			$folders[] = strtolower( strtok( $file, '/' ) );
		}
	}

	return array_values( array_unique( $folders ) );
}

/**
 * Which SEO plugin decides what is kept out of search engines.
 *
 * 'yoast' and 'rankmath' are the two this file knows how to read: what they keep out of
 * search results, and what structured data they print. Anything else, or two at once,
 * is 'other'. The llms.txt then names no individual page (see
 * inspry_toolkit_ai_restricted_reason()) and no business basics are printed, because
 * most SEO plugins print an organization of their own.
 *
 * @param string[] $folders Active plugin folder names.
 * @return string 'none', 'yoast', 'rankmath' or 'other'.
 */
function inspry_toolkit_ai_seo_plugin( $folders ) {
	$found  = array();
	// Both the constant and the folder: a must-use copy has no folder in the active list.
	$others = array( 'AIOSEO_VERSION', 'SEOPRESS_VERSION', 'THE_SEO_FRAMEWORK_VERSION', 'SLIM_SEO_VER', 'SMARTCRAWL_VERSION', 'SQ_VERSION' );
	$slugs  = array(
		'all-in-one-seo-pack', 'all-in-one-seo-pack-pro', 'wp-seopress', 'wp-seopress-pro', 'autodescription', 'slim-seo', 'slim-seo-pro',
		'smartcrawl-seo', 'wpmu-dev-seo', 'squirrly-seo', 'wp-meta-seo', 'seo-key', 'seo-key-pro', 'surerank', 'siteseo', 'siteseo-pro',
		'platinum-seo-pack', 'premium-seo-pack', 'seo-simple-pack', 'seo-ultimate', 'the-seo-engine', 'seo-engine',
	);

	if ( array_intersect( $folders, $slugs ) ) {
		$found[] = 'other';
	}

	if ( defined( 'WPSEO_VERSION' ) ) {
		$found[] = 'yoast';
	}

	if ( defined( 'RANK_MATH_VERSION' ) ) {
		$found[] = 'rankmath';
	}

	foreach ( $others as $constant ) {
		if ( defined( $constant ) ) {
			$found[] = 'other';
		}
	}

	$found = array_values( array_unique( $found ) );

	if ( ! $found ) {
		return 'none';
	}

	return 1 === count( $found ) ? $found[0] : 'other';
}

/**
 * Why llms.txt carries only the heading, the summary and the home page, or ''.
 *
 * A published page is not always a public one: a membership, course or wholesale
 * plugin hides content that WordPress still calls published, and an SEO plugin whose
 * settings this file cannot read may be keeping pages out of search results. In both
 * cases no page is named.
 *
 * @param string[] $folders Active plugin folder names.
 * @param string   $seo     Result of inspry_toolkit_ai_seo_plugin().
 * @return string
 */
function inspry_toolkit_ai_restricted_reason( $folders, $seo ) {
	/**
	 * Filters the plugin folder names that hide published content from the public.
	 *
	 * @param string[] $gating Folder names under wp-content/plugins.
	 */
	$gating = (array) apply_filters(
		'agency_toolkit_ai_readiness_gating_plugins',
		array(
			// Memberships and access control.
			'memberpress', 'restrict-content-pro', 'restrict-content', 'paid-memberships-pro', 'woocommerce-memberships',
			'ultimate-member', 's2member', 'simple-membership', 'members', 'wishlist-member', 'wishlist-member-x', 'memberdash',
			'armember', 'armember-membership', 'user-access-manager', 'content-control', 'profile-builder', 'paid-member-subscriptions',
			'password-protected', 'wp-force-login', 'wp-private-content-plus', 'fluent-community', 'buddyboss-platform', 'wicked-block-conditions',
			// Courses.
			'sfwd-lms', 'lifterlms', 'learnpress', 'tutor', 'sensei-lms', 'masterstudy-lms-learning-management-system', 'wp-courseware',
			// Wholesale and B2B catalogs.
			'woocommerce-wholesale-prices', 'woocommerce-wholesale-prices-premium', 'woocommerce-wholesale-pricing', 'b2bking',
			'b2bking-wholesale-for-woocommerce', 'wholesalex', 'woocommerce-b2b', 'b2b-for-woocommerce', 'woocommerce-private-store',
			'woocommerce-protected-categories', 'wholesale-market-for-woocommerce', 'woocommerce-catalog-visibility-options',
		)
	);

	$gates = array_values( array_intersect( $folders, array_map( 'strval', $gating ) ) );

	if ( $gates ) {
		return 'plugin:' . $gates[0];
	}

	return 'other' === $seo ? 'seo_plugin_not_read' : '';
}

/**
 * Whether the SEO plugin keeps a post or a term out of search results.
 *
 * Yoast: the post's own setting ('1' keeps it out, '2' puts it in) beats its post
 * type's default; terms work the same way from one option. Rank Math is asked through
 * its own helper, the one its sitemap and its llms.txt use. Any doubt is "kept out".
 * Jetpack's per-page setting is read whichever plugin is active.
 *
 * @param string       $seo    Result of inspry_toolkit_ai_seo_plugin().
 * @param WP_Post|WP_Term $object Post or term.
 * @return bool
 */
function inspry_toolkit_ai_is_noindex( $seo, $object ) {
	$is_term = $object instanceof WP_Term;

	if ( ! $is_term && get_post_meta( $object->ID, 'jetpack_seo_noindex', true ) ) {
		return true;
	}

	if ( 'yoast' === $seo ) {
		$titles = (array) get_option( 'wpseo_titles', array() );

		if ( $is_term ) {
			$meta = get_option( 'wpseo_taxonomy_meta', array() );
			$own  = isset( $meta[ $object->taxonomy ][ $object->term_id ]['wpseo_noindex'] ) ? $meta[ $object->taxonomy ][ $object->term_id ]['wpseo_noindex'] : 'default';

			if ( 'noindex' === $own || 'index' === $own ) {
				return 'noindex' === $own;
			}

			return ! empty( $titles[ 'noindex-tax-' . $object->taxonomy ] );
		}

		$own = (string) get_post_meta( $object->ID, '_yoast_wpseo_meta-robots-noindex', true );

		if ( '1' === $own || '2' === $own ) {
			return '1' === $own;
		}

		return ! empty( $titles[ 'noindex-' . $object->post_type ] );
	}

	if ( 'rankmath' === $seo ) {
		$method = array( 'RankMath\Helper', $is_term ? 'is_term_indexable' : 'is_post_indexable' );

		if ( ! is_callable( $method ) ) {
			return true;
		}

		try {
			return true !== call_user_func( $method, $is_term ? $object : $object->ID );
		} catch ( \Throwable $e ) {
			return true;
		}
	}

	return false;
}

/**
 * Whether a post may be named in llms.txt: published, public, not password
 * protected, not kept out of search results, and not a cart, checkout or account page.
 *
 * @param WP_Post|null $post Post.
 * @param string       $seo  Result of inspry_toolkit_ai_seo_plugin().
 * @return bool
 */
function inspry_toolkit_ai_post_listable( $post, $seo ) {
	if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || '' !== $post->post_password ) {
		return false;
	}

	if ( ! is_post_type_viewable( $post->post_type ) || 'attachment' === $post->post_type ) {
		return false;
	}

	if ( function_exists( 'wc_get_page_id' ) && in_array( $post->ID, array( wc_get_page_id( 'cart' ), wc_get_page_id( 'checkout' ), wc_get_page_id( 'myaccount' ) ), true ) ) {
		return false;
	}

	return ! inspry_toolkit_ai_is_noindex( $seo, $post );
}

/**
 * The pages the site's main menu links to, or its top-level pages without a menu.
 *
 * The menu is the one at the first location whose name says it is the main one, else
 * the first registered location that has a menu. The page a menu item points at is
 * judged, never the menu item: that is always "published". A menu that names no page
 * of this site (page builders often use plain links) counts as no menu.
 *
 * @param string $seo  Result of inspry_toolkit_ai_seo_plugin().
 * @param array  $lang Query arguments for the site's default language.
 * @return array[]
 */
function inspry_toolkit_ai_llms_pages( $seo, $lang ) {
	$assigned = (array) get_nav_menu_locations();
	$menu     = 0;

	foreach ( array_keys( (array) get_registered_nav_menus() ) as $location ) {
		if ( empty( $assigned[ $location ] ) || ! wp_get_nav_menu_object( $assigned[ $location ] ) ) {
			continue;
		}

		if ( preg_match( '/primary|main|header/i', (string) $location ) ) {
			$menu = (int) $assigned[ $location ];
			break;
		}

		$menu = $menu ? $menu : (int) $assigned[ $location ];
	}

	$posts = array();

	if ( $menu ) {
		foreach ( (array) wp_get_nav_menu_items( $menu ) as $item ) {
			if ( isset( $item->type, $item->object_id ) && 'post_type' === $item->type ) {
				$posts[] = get_post( (int) $item->object_id );
			}
		}
	}

	$entries = inspry_toolkit_ai_llms_entries( $posts, $seo, 20 );

	if ( $entries ) {
		return $entries;
	}

	return inspry_toolkit_ai_llms_entries(
		get_posts(
			array_merge(
				array(
					'post_type'        => 'page',
					'post_parent'      => 0,
					'has_password'     => false,
					'orderby'          => 'menu_order title',
					'order'            => 'ASC',
					'numberposts'      => 60,
					'suppress_filters' => false,
				),
				$lang
			)
		),
		$seo,
		20
	);
}

/**
 * Titles and addresses of the posts that may be named, up to a limit.
 *
 * @param array  $posts Posts (null entries are skipped).
 * @param string $seo   Result of inspry_toolkit_ai_seo_plugin().
 * @param int    $limit How many.
 * @return array[]
 */
function inspry_toolkit_ai_llms_entries( $posts, $seo, $limit ) {
	$entries = array();
	$front   = (int) get_option( 'page_on_front' );

	foreach ( (array) $posts as $post ) {
		// The home page is listed first, on its own.
		if ( ! inspry_toolkit_ai_post_listable( $post, $seo ) || ( $front && $front === $post->ID ) ) {
			continue;
		}

		$entries[ $post->ID ] = array(
			'title' => $post->post_title,
			'url'   => (string) get_permalink( $post ),
		);

		if ( count( $entries ) >= $limit ) {
			break;
		}
	}

	return array_values( $entries );
}

/**
 * WooCommerce's product categories, largest first, without empty ones and without
 * the default one ("Uncategorized").
 *
 * A category whose products are all hidden from the catalog is empty to a shopper.
 * WooCommerce keeps that count itself, beside WordPress's.
 *
 * @param string $seo  Result of inspry_toolkit_ai_seo_plugin().
 * @param array  $lang Query arguments for the site's default language.
 * @return array[]
 */
function inspry_toolkit_ai_llms_product_categories( $seo, $lang ) {
	if ( ! class_exists( 'WooCommerce' ) || ! taxonomy_exists( 'product_cat' ) ) {
		return array();
	}

	$terms = get_terms(
		array_merge(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'number'     => 60,
				'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
			),
			$lang
		)
	);

	$entries = array();

	foreach ( is_array( $terms ) ? $terms : array() as $term ) {
		$url = $term instanceof WP_Term ? get_term_link( $term ) : '';

		if ( ! is_string( $url ) || '' === $url || inspry_toolkit_ai_is_noindex( $seo, $term ) ) {
			continue;
		}

		$visible = get_term_meta( $term->term_id, 'product_count_product_cat', true );

		if ( '' !== $visible && (int) $visible < 1 ) {
			continue;
		}

		$entries[] = array(
			'title' => $term->name,
			'url'   => $url,
		);

		if ( count( $entries ) >= 20 ) {
			break;
		}
	}

	return $entries;
}

/**
 * This site's llms.txt.
 *
 * Built on every request rather than cached. It replaces a 404 page, which costs the
 * site more than these few queries do, and a page that was just unpublished must not
 * live on in a stored copy.
 *
 * @param string $summary The stored one-line summary, or ''.
 * @return array array( 'body' => string, 'restricted' => string )
 */
function inspry_toolkit_ai_llms_build( $summary ) {
	$folders    = inspry_toolkit_ai_active_plugin_folders();
	$seo        = inspry_toolkit_ai_seo_plugin( $folders );
	$restricted = inspry_toolkit_ai_restricted_reason( $folders, $seo );
	$tagline    = inspry_toolkit_ai_plain_line( get_option( 'blogdescription' ) );

	// WordPress's own placeholder says nothing about the business.
	if ( '' === $summary && ! in_array( $tagline, array( 'Just another WordPress site', __( 'Just another WordPress site' ) ), true ) ) { // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- core's own string.
		$summary = $tagline;
	}

	$sections = array(
		'Pages' => array(
			array(
				'title' => 'Home',
				'url'   => home_url( '/' ),
			),
		),
	);

	if ( '' === $restricted ) {
		// The file is in the site's default language. WPML answers in the language of the
		// request and Polylang, in the REST preview, in all of them at once.
		do_action( 'wpml_switch_language', apply_filters( 'wpml_default_language', null ) );
		$lang = function_exists( 'pll_default_language' ) && pll_default_language() ? array( 'lang' => pll_default_language() ) : array();

		$posts = array_merge(
			array(
				'post_type'        => 'post',
				'has_password'     => false,
				'numberposts'      => 40,
				'suppress_filters' => false,
			),
			$lang
		);

		$sections['Pages']    = array_merge( $sections['Pages'], inspry_toolkit_ai_llms_pages( $seo, $lang ) );
		$sections['Products'] = inspry_toolkit_ai_llms_product_categories( $seo, $lang );
		$sections['Posts']    = inspry_toolkit_ai_llms_entries( get_posts( $posts ), $seo, 10 );

		do_action( 'wpml_switch_language', null );
	}

	/**
	 * Filters what llms.txt lists.
	 *
	 * @param array[] $sections   Heading => list of array( 'title' => string, 'url' => string ).
	 * @param string  $restricted Why no individual page is listed, or ''.
	 */
	$sections = (array) apply_filters( 'agency_toolkit_ai_readiness_llms_entries', $sections, $restricted );

	return array(
		'body'       => inspry_toolkit_ai_llms_body( get_option( 'blogname' ), $summary, $sections ),
		'restricted' => $restricted,
	);
}

/**
 * The active plugin that publishes its own llms.txt, or ''.
 *
 * Only plugins that do nothing else are listed. An SEO plugin with an llms.txt option
 * writes a file or adds an address of its own, and either of those is served before
 * ours is even considered.
 *
 * @param string[] $folders Active plugin folder names.
 * @return string Folder name.
 */
function inspry_toolkit_ai_llms_plugin( $folders ) {
	$known = array(
		'website-llms-txt',
		'llms-full-txt-generator',
		'llms-txt-curator',
		'jumpsuitai-llms-txt',
		'llmagnet-llm-txt-generator',
		'auto-llms-generator',
		'dynamic-llms-txt-generator',
		'coding-bunny-llms-generator',
		'hs3dev-ai-content-index-llmstxt',
		'nt-llms-txt-builder',
		'crawlbrief-llms-txt',
		'project-llmstxt',
		'odyssey-llms',
	);

	$active = array_values( array_intersect( $folders, $known ) );

	return $active ? $active[0] : '';
}

/*
 * ---------------------------------------------------------------------------
 * The business basics
 * ---------------------------------------------------------------------------
 */

/**
 * The structured data for the front page, or null when no name is stored.
 *
 * Only three facts, all already public. The name is the one entered in the settings
 * and never the site title, which is often a slogan.
 *
 * @param string $name Stored business name.
 * @return array|null
 */
function inspry_toolkit_ai_identity_data( $name ) {
	$name = inspry_toolkit_ai_plain_line( $name );

	if ( '' === $name ) {
		return null;
	}

	$data = array(
		'@context' => 'https://schema.org',
		'@type'    => 'Organization',
		'@id'      => home_url( '/#business-basics' ),
		'name'     => $name,
		'url'      => home_url( '/' ),
	);

	// The theme's logo first; a site icon is a favicon and only better than nothing.
	foreach ( array( get_theme_mod( 'custom_logo' ), get_option( 'site_icon' ) ) as $image ) {
		$image = is_scalar( $image ) ? (int) $image : 0;
		$url   = $image > 0 && wp_attachment_is_image( $image ) ? wp_get_attachment_image_url( $image, 'full' ) : '';

		if ( $url ) {
			$data['logo'] = $url;
			break;
		}
	}

	return $data;
}

/**
 * The active plugin, other than Yoast and Rank Math, that may print an organization of
 * its own, or ''. Two that disagree are worse than none, so nothing is printed then.
 *
 * @param string[] $folders Active plugin folder names.
 * @param string   $seo     Result of inspry_toolkit_ai_seo_plugin().
 * @return string
 */
function inspry_toolkit_ai_identity_rival( $folders, $seo ) {
	if ( 'other' === $seo ) {
		return 'seo_plugin_not_read';
	}

	$schema = array_values( array_intersect( $folders, array( 'schema-and-structured-data-for-wp', 'wpsso', 'schema', 'wp-schema-pro', 'wp-seo-structured-data-schema', 'schema-app-structured-data-for-schemaorg' ) ) );

	return $schema ? 'plugin:' . $schema[0] : '';
}

/**
 * The script tag for the structured data.
 *
 * The HEX flags turn <, > and & into \u escapes, so no name can close the tag or open
 * a comment inside it.
 *
 * @param array $data Structured data.
 * @return string
 */
function inspry_toolkit_ai_identity_html( $data ) {
	$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

	return $json ? '<script type="application/ld+json">' . $json . "</script>\n" : '';
}

/**
 * Whether a list of structured data pieces names a business or a person.
 *
 * Yoast's graph and Rank Math's data are both lists of pieces with an '@type', which
 * is a string or a list of them.
 *
 * @param mixed $pieces Structured data pieces.
 * @return bool
 */
function inspry_toolkit_ai_has_entity( $pieces ) {
	foreach ( is_array( $pieces ) ? $pieces : array() as $piece ) {
		$types = is_array( $piece ) && isset( $piece['@type'] ) ? (array) $piece['@type'] : array();

		foreach ( $types as $type ) {
			if ( is_string( $type ) && preg_match( '/^(Person|Organization|Corporation|LocalBusiness|[A-Za-z]*(Business|Organization|Store|Restaurant|Agency))$/', $type ) ) {
				return true;
			}
		}
	}

	return false;
}

/*
 * ---------------------------------------------------------------------------
 * The preview the settings REST route returns
 * ---------------------------------------------------------------------------
 */

/**
 * What other plugins echo into robots.txt, or null when it could not be read.
 *
 * Called from the REST route, where nothing printed here may reach the response: the
 * JSON would no longer be JSON. So there are two buffers. The inner one is read. The
 * outer one only catches what escapes it when a plugin closes or flushes a buffer it
 * did not open, and is always thrown away. If the depth is not as it was left, the
 * answer is "could not be read". A plugin that exits here ends the request, and
 * nothing in PHP can prevent that.
 *
 * @return string|null
 */
function inspry_toolkit_ai_capture_robots() {
	$depth   = ob_get_level();
	$flushed = false;

	ob_start();
	ob_start(
		static function ( $buffer, $phase ) use ( &$flushed ) {
			if ( ( $phase & PHP_OUTPUT_HANDLER_FLUSH ) && ! ( $phase & PHP_OUTPUT_HANDLER_FINAL ) ) {
				$flushed = true;
			}
			return $buffer;
		}
	);

	do_action( 'do_robotstxt' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's hook.

	$text = ob_get_level() === $depth + 2 && ! $flushed ? (string) ob_get_contents() : null;

	while ( ob_get_level() > $depth ) {
		ob_end_clean();
	}

	return $text;
}

/**
 * The text core's do_robots() starts from. Core has no function that returns it.
 *
 * @return string
 */
function inspry_toolkit_ai_core_robots() {
	$path = (string) wp_parse_url( site_url(), PHP_URL_PATH );

	return "User-agent: *\nDisallow: {$path}/wp-admin/\nAllow: {$path}/wp-admin/admin-ajax.php\n";
}

/**
 * Everything the site would publish with the given settings, and why not.
 *
 * Asked for by a dry run (with the settings as they would be after the write) and by a
 * GET with ?include=ai_readiness. It runs other plugins' robots.txt code and several
 * queries, so an ordinary GET does not include it.
 *
 * @param array $settings Option name => canonical value.
 * @return array
 */
function inspry_toolkit_ai_preview( $settings ) {
	$value = static function ( $name ) use ( $settings ) {
		return isset( $settings[ 'inspry_toolkit_' . $name ] ) ? $settings[ 'inspry_toolkit_' . $name ] : '';
	};

	$site    = inspry_toolkit_ai_site_stand_down();
	$enabled = inspry_toolkit_settings_is_on( $value( 'ai_readiness' ) );

	// robots.txt. The module's own callbacks act only inside a real robots.txt request,
	// so neither hook fired here can add the block to the text it is judged on.
	$echoed   = inspry_toolkit_ai_capture_robots();
	$filtered = (string) apply_filters( 'robots_txt', inspry_toolkit_ai_core_robots(), get_option( 'blog_public' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's hook.

	// Core labels robots.txt as plain text, and a plugin on either hook may do the same.
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST && ! headers_sent() ) {
		header( 'Content-Type: application/json; charset=' . get_option( 'blog_charset' ) );
	}

	$robots   = $site;
	$reaches  = inspry_toolkit_ai_root_addresses_work();

	if ( '' === $robots && inspry_toolkit_ai_physical_file( 'robots.txt' ) ) {
		$robots = 'physical_file';
	}

	if ( '' === $robots && ! $reaches ) {
		$robots = 'plain_permalinks';
	}

	if ( '' === $robots ) {
		$robots = inspry_toolkit_ai_robots_stand_down( $echoed, $filtered );
	}

	// llms.txt.
	$folders = inspry_toolkit_ai_active_plugin_folders();
	$plugin  = inspry_toolkit_ai_llms_plugin( $folders );
	$llms    = inspry_toolkit_ai_llms_build( (string) $value( 'ai_readiness_summary' ) );
	$served  = 'module';

	if ( inspry_toolkit_ai_physical_file( 'llms.txt' ) ) {
		$served = 'physical_file';
	} elseif ( '' !== $plugin ) {
		$served = 'plugin:' . $plugin;
	} elseif ( ! $reaches ) {
		$served = 'nothing:plain_permalinks';
	}

	// The business basics. Whether Yoast or Rank Math prints an organization of its own is
	// only known while the home page is being built, so the preview says who decides.
	$seo      = inspry_toolkit_ai_seo_plugin( $folders );
	$identity = inspry_toolkit_ai_identity_data( (string) $value( 'ai_readiness_business_name' ) );
	$silent   = $site;

	if ( '' === $silent ) {
		$silent = inspry_toolkit_ai_identity_rival( $folders, $seo );
	}

	if ( '' === $silent && null === $identity ) {
		$silent = 'no_business_name';
	}

	return array(
		'enabled'    => $enabled,
		'stood_down' => $site,
		'robots'     => array(
			'stood_down' => $robots,
			'block'      => inspry_toolkit_ai_robots_block(),
			'preview'    => null === $echoed ? null : $echoed . $filtered . ( $enabled && '' === $robots ? inspry_toolkit_ai_robots_block() : '' ),
		),
		'llms'       => array(
			'enabled'    => $enabled && inspry_toolkit_settings_is_on( $value( 'ai_readiness_llms_txt' ) ),
			'served_by'  => $served,
			'restricted' => $llms['restricted'],
			'preview'    => $llms['body'],
		),
		'identity'   => array(
			'enabled'    => $enabled && inspry_toolkit_settings_is_on( $value( 'ai_readiness_identity' ) ),
			'stood_down' => $silent,
			'unless'     => in_array( $seo, array( 'yoast', 'rankmath' ), true ) ? $seo . '_prints_its_own' : '',
			'preview'    => $identity,
		),
	);
}

/**
 * Record who last changed these settings through the REST route.
 *
 * Changes made on the settings page are made by someone looking at it. A change that
 * arrives over REST is not, and these settings decide what the public site says.
 *
 * @param array[] $changed Entries of array( 'option', 'old', 'new' ).
 * @return void
 */
function inspry_toolkit_ai_record_rest_change( $changed ) {
	$ours = array();

	foreach ( $changed as $change ) {
		if ( 0 === strpos( $change['option'], 'inspry_toolkit_ai_readiness' ) ) {
			$ours[] = $change;
		}
	}

	if ( ! $ours ) {
		return;
	}

	$user = wp_get_current_user();

	update_option(
		'inspry_toolkit_ai_last_rest_change',
		array(
			'user'    => $user->exists() ? $user->user_login : '',
			'time'    => time(),
			'changed' => $ours,
		),
		false
	);
}
add_action( 'inspry_toolkit_settings_rest_changed', 'inspry_toolkit_ai_record_rest_change' );
