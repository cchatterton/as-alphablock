<?php
/**
 * File: AlphaBlock
 *
 * @subpackage Blocks
 * @version    3.4.3
 * @author     Chris Chatterton
 *
 * Release Notes:
 * 3.4.3 20261207: Combine header tag/class support with striped editor previews.
 * 3.4.2 20261112: Place Block Title guidance below the controls.
 * 3.4.1 20261112: Add selectable header tags and optional header classes.
 * 3.4.1 20261201: Render styled Card/List results with a striped, noninteractive editor overlay.
 * 3.4.0 20261112: Add opt-in plain List output; default Card output is retained.
 * 3.3.4 20261105: Treat posts_per_row -1 as all selected posts in one row.
 * 3.3.3 20261030: Add opt-in JSON debug flag for final query arguments.
 * 3.3.0 20261030: Extract tokens/args, add waterfall Build and Post Attributes.
 * 3.2.1 20261029: Replace %me% and %me->slug% throughout input values in one pass.
 * 3.2.0 20261025: Separate raw values, token replacement and processing.
 * 3.1.11 20261025: Give each token its own independent replacement block.
 * 3.1.10 20261025: Replace %me% with an ID and %mine% with owner meta before queries.
 * 3.1.9 20261025: Process resolved and literal filter values identically.
 * 3.1.8 20261025: Resolve %me% by filter context before building queries.
 * 3.1.7 20261023: Restore 3.1.4 behavior and document the template sections.
 * 3.1.4 20261022: Treat a null post_type (- Select -) as WordPress any for all queries.
 * 3.1.3 20261022: Render the posts selected by the owning FAQ's relates_to field, across post types.
 * 3.1.2 20261022 CC: Match relates_to relationship fields against the owning post ID for Meta %me% filters.
 * 3.1  20260828 CC: Added whose_family support for %me%, hierarchy root 0 and explicit post IDs.
 * 3.0  20260827 CC: Family queries always use the owning page's post type.
 * 2.9  20260827 CC: Preserve a null post_type so Family queries inherit the owning post type.
 * 2.8  20260827 CC: JSON is now the single source for the block configuration.
 * 2.7  20260825 CC: Resolve Help Guides wiki_id when rendering Wiki content internally
 * 2.6  20260825 CC: Resolve private-page context from authenticated wp-admin iframe requests
 * 2.5  20260825 CC: Resolve postId and postType from ACF and WordPress block context
 * 2.4  20260825 CC: Resolve the owning post consistently for post type and Family relationships
 * 2.3  20260825 CC: Resolve an empty post type from the current page before building any query
 * 2.2  20260825 CC: Implemented additive Family queries for parents, children, uncles/aunties, siblings and grandparents
 * 2.1  20251108 CC: Accept runtime attributes via $block['attrs']['data'] (overrides ACF fields)
 * 2.0  20250906 CC: Converted to ACF framework
 * 1.9  20250325_CC: Extended for includes as comma seperated ids or meta key & support for "Any" post type.
 * 1.8  20250312 CC: Added support for hierarchical content (parents, children and siblings) + Added Language Support with WPML
 * 1.7  20250110 CC: Extended %me% as %mine%
 * 1.6  20250108 CC: Added includes
 * 1.5  20241220 CC: Added Unique for Random
 * 1.4  20241213 CC: added suppot for .my-grid and block_classes()
 * 1.3  20241212 CC: added support for random sorting
 * 1.2  20241211 CC: added support for no content
 * 1.1  20241210 CC: added %me% support
 * 1.0  20241203 CC: Clone of Superblock v1.2
 */

/* ================================================================
 * 1. GET RAW VALUES
 * Read the JSON and runtime overrides, then identify the post containing
 * this block. No card query or rendering happens in this step.
 * ================================================================ */

/*
 * Load the complete block configuration from one ACF field.
 * This is the only get_field() call in the template.
 */
$raw_json = get_field('json');

/* Allow callers to replace the complete JSON payload at runtime. */
if (isset($block['attrs']['data']['json'])) {
	$raw_json = $block['attrs']['data']['json'];
}

$json_error   = '';
$decoded_json = [];

/* Accept either an already-decoded array or JSON text from the ACF field. */
if (is_array($raw_json)) {
	$decoded_json = $raw_json;
} elseif (is_string($raw_json) && trim($raw_json) !== '') {
	$decoded_json = json_decode($raw_json, true);

	if (!is_array($decoded_json)) {
		$json_error   = json_last_error_msg();
		$decoded_json = [];
	}
}

/*
 * Safe defaults are used for missing properties and invalid/empty JSON.
 * Values present in the JSON replace these defaults.
 */
$block_defaults = [
	'header_level'  => 2,
	'header_tag'    => '',
	'header_class'  => '',
	'header'        => '',
	'total_posts'   => 3,
	'post_type'     => null,
	'order_by'      => 'date',
	'sort_order'    => 'ASC',
	'query_logic'   => 'None',
	'filters'       => [],
	'show_as'       => 'card',
	'list_ul_class' => '',
	'list_li_class' => '',
	'list_a_class'  => '',
	'list_icon'     => '',
	'posts_per_row' => 3,
	'card'          => null,
	'layout'        => 'Wrap',
	'mobile_layout' => 'Wrap',
	'show_links'    => [],
	'whose_family'  => '%me%',
	'family'        => [],
	'include_posts' => [],
	'exclude_posts' => [],
	'debug'         => 0,
];

$block_values = array_replace(
	$block_defaults,
	$decoded_json
);

/*
 * Preserve the existing 2.1 individual runtime overrides. This does not
 * perform any additional ACF reads.
 */
$runtime_data = $block['attrs']['data'] ?? [];

if (is_array($runtime_data)) {
	foreach (array_keys($block_defaults) as $field_name) {
		if (array_key_exists($field_name, $runtime_data)) {
			$block_values[$field_name] =
				$runtime_data[$field_name];
		}
	}
}

global $post;

/*
 * Resolve the post that owns this block.
 *
 * ACF can render the template from the front end, block editor,
 * an iframe or an internal Wiki request. The global $post is
 * deliberately the final fallback rather than the source of truth.
 */
$alphablock_acf_context =
	isset($context) &&
	is_array($context)
		? $context
		: [];

$alphablock_wp_context =
	isset($wp_block) &&
	is_object($wp_block) &&
	isset($wp_block->context) &&
	is_array($wp_block->context)
		? $wp_block->context
		: [];

$alphablock_attribute_context =
	isset($block['context']) &&
	is_array($block['context'])
		? $block['context']
		: [];

$alphablock_admin_post_id = 0;

/* In authenticated editor requests, recover the edited post ID if needed. */
if (is_admin() && is_user_logged_in()) {
	$alphablock_validate_admin_post_id =
		static function ($value) {
			if (!is_scalar($value)) {
				return 0;
			}

			$value = sanitize_text_field(
				wp_unslash((string) $value)
			);

			if (
				!preg_match(
					'/(\d+)$/',
					$value,
					$matches
				)
			) {
				return 0;
			}

			$candidate_id = absint($matches[1]);

			if (
				!$candidate_id ||
				!get_post($candidate_id) ||
				(
					!current_user_can(
						'read_post',
						$candidate_id
					) &&
					!current_user_can(
						'edit_post',
						$candidate_id
					)
				)
			) {
				return 0;
			}

			return $candidate_id;
		};

	$alphablock_request_keys = [
		'post_id',
		'postId',
		'post',
		'page_id',
		'p',
		'wiki_id',
	];

	foreach (
		$alphablock_request_keys
		as $alphablock_request_key
	) {
		if (
			!isset(
				$_REQUEST[
					$alphablock_request_key
				]
			)
		) {
			continue;
		}

		$alphablock_admin_post_id =
			$alphablock_validate_admin_post_id(
				$_REQUEST[
					$alphablock_request_key
				]
			);

		if ($alphablock_admin_post_id) {
			break;
		}
	}

	if (!$alphablock_admin_post_id) {
		$alphablock_referer = wp_get_referer();

		$alphablock_referer_query =
			$alphablock_referer
				? wp_parse_url(
					$alphablock_referer,
					PHP_URL_QUERY
				)
				: '';

		if ($alphablock_referer_query) {
			$alphablock_referer_args = [];

			wp_parse_str(
				$alphablock_referer_query,
				$alphablock_referer_args
			);

			foreach (
				$alphablock_request_keys
				as $alphablock_request_key
			) {
				if (
					!isset(
						$alphablock_referer_args[
							$alphablock_request_key
						]
					)
				) {
					continue;
				}

				$alphablock_admin_post_id =
					$alphablock_validate_admin_post_id(
						$alphablock_referer_args[
							$alphablock_request_key
						]
					);

				if ($alphablock_admin_post_id) {
					break;
				}
			}
		}
	}
}

/* Prefer block/ACF context, then the request, queried object and global post. */
$alphablock_post_candidates = [
	isset($post_id)
		? absint($post_id)
		: 0,

	isset($alphablock_acf_context['postId'])
		? absint(
			$alphablock_acf_context['postId']
		)
		: 0,

	isset($alphablock_wp_context['postId'])
		? absint(
			$alphablock_wp_context['postId']
		)
		: 0,

	isset($alphablock_attribute_context['postId'])
		? absint(
			$alphablock_attribute_context['postId']
		)
		: 0,

	isset($alphablock_acf_context['hostPostId'])
		? absint(
			$alphablock_acf_context['hostPostId']
		)
		: 0,

	$alphablock_admin_post_id,

	absint(get_queried_object_id()),

	!empty($post->ID)
		? absint($post->ID)
		: 0,
];

$alphablock_post_id   = 0;
$alphablock_post_type = false;

foreach (
	array_unique(
		array_filter(
			$alphablock_post_candidates
		)
	)
	as $alphablock_post_candidate
) {
	$alphablock_candidate_type = get_post_type(
		$alphablock_post_candidate
	);

	if ($alphablock_candidate_type) {
		$alphablock_post_id =
			$alphablock_post_candidate;

		$alphablock_post_type =
			$alphablock_candidate_type;

		break;
	}
}

if (!$alphablock_post_type) {
	$alphablock_context_post_types = array_filter([
		$alphablock_acf_context['postType']
			?? '',

		$alphablock_wp_context['postType']
			?? '',

		$alphablock_attribute_context['postType']
			?? '',
	]);

	if (!empty($alphablock_context_post_types)) {
		$alphablock_post_type = sanitize_key(
			reset($alphablock_context_post_types)
		);
	}
}

if (!$alphablock_post_type) {
	$alphablock_queried_object =
		get_queried_object();

	if (
		is_object($alphablock_queried_object) &&
		!empty($alphablock_queried_object->ID) &&
		!empty(
			$alphablock_queried_object->post_type
		)
	) {
		$alphablock_post_id = absint(
			$alphablock_queried_object->ID
		);

		$alphablock_post_type =
			$alphablock_queried_object->post_type;
	}
}

/* ================================================================
 * 2. REPLACE TOKENS
 * Resolve all configured string values once, using the owning post context.
 * ================================================================ */
require_once __DIR__ . '/tokens.php';
$block_values = alphablock_replace_tokens($block_values, $alphablock_post_id);

/* ================================================================
 * 3. PROCESS
 * Normalize values, build the query and render cards. This step does not
 * check whether any value was typed directly or produced by a token.
 * ================================================================ */

/*
 * Normalize configuration types and limits once. Later sections can then
 * use these values without checking every possible editor input shape.
 */
/* Older blocks store a numeric header_level; newer controls can store a tag
 * in header_level or in an explicit header_tag. Never render arbitrary tags.
 */
$header_type = $block_values['header_tag'];
if (!is_string($header_type) || trim($header_type) === '') {
	$header_type = $block_values['header_level'];
}
if (is_scalar($header_type) && is_numeric($header_type)) {
	$header_tag = 'h' . min(6, max(1, (int) $header_type));
} else {
	$header_tag = is_string($header_type) ? strtolower(trim($header_type)) : '';
	if (!in_array($header_tag, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'span', 'p', 'div'], true)) {
		$header_tag = 'h2';
	}
}
$header_class = is_scalar($block_values['header_class'])
	? trim((string) $block_values['header_class']) : '';
$header_class = implode(' ', array_filter(array_map('sanitize_html_class', preg_split('/\s+/', $header_class))));

$block_values['header'] =
	(string) $block_values['header'];

$block_values['total_posts'] =
	(int) $block_values['total_posts'];

$block_values['post_type'] =
	is_scalar($block_values['post_type'])
		? sanitize_key(
			(string) $block_values['post_type']
		)
		: '';

$block_values['order_by'] =
	$block_values['order_by'] ?: 'date';

$block_values['sort_order'] =
	strtoupper(
		(string) $block_values['sort_order']
	) === 'DESC'
		? 'DESC'
		: 'ASC';

$block_values['query_logic'] =
	$block_values['query_logic'] ?: 'None';

$block_values['filters'] =
	is_array($block_values['filters'])
		? $block_values['filters']
		: [];

$block_values['family'] =
	is_array($block_values['family'])
		? $block_values['family']
		: [];

$block_values['show_links'] =
	is_array($block_values['show_links'])
		? $block_values['show_links']
		: [];

$whose_family = trim((string) $block_values['whose_family']);

if (preg_match('/^\d+$/', $whose_family)) {
	$block_values['whose_family'] =
		(int) $whose_family;
} else {
	$block_values['whose_family'] = $alphablock_post_id;
}

$block_values['include_posts'] = array_values(
	array_filter(
		array_map(
			'intval',
			(array) $block_values['include_posts']
		)
	)
);

$block_values['exclude_posts'] = array_values(
	array_filter(
		array_map(
			'intval',
			(array) $block_values['exclude_posts']
		)
	)
);

$posts_per_row = (int) $block_values['posts_per_row'];
$block_values['posts_per_row'] = $posts_per_row === -1
	? -1
	: max(1, $posts_per_row);

// Debug is opt-in through JSON (or a runtime override), never inferred as truthy.
$block_values['debug'] = in_array($block_values['debug'], [1, '1'], true) ? 1 : 0;

// Only an explicit List selection activates the new renderer.
$is_list = is_string($block_values['show_as']) && strtolower(trim($block_values['show_as'])) === 'list';
$block_values['show_as'] = $is_list ? 'list' : 'card';
foreach (['list_ul_class', 'list_li_class', 'list_a_class', 'list_icon'] as $list_key) {
	$block_values[$list_key] = is_scalar($block_values[$list_key])
		? trim((string) $block_values[$list_key])
		: '';
}

/* The selected Card post supplies the slug used by Magic_Card below. */
$card_id = (int) $block_values['card'];

$card_post =
	!$is_list && $card_id > 0
		? get_post($card_id)
		: null;

$card_slug =
	$card_post instanceof WP_Post
		? $card_post->post_name
		: '';

/* Editor previews use the same query/render path as the front end.
 * Invalid configuration gets a useful message instead of an unrelated query.
 */
$is_editor_preview = !empty($is_preview);
if ($is_editor_preview && ($json_error !== '' || (!$is_list && $card_slug === ''))) {
	$message = $json_error !== ''
		? 'AlphaBlock JSON error: ' . $json_error
		: 'AlphaBlock: choose a Card in Show Posts, or switch Show as to List.';
	echo '<div class="block-meta" role="status">' . esc_html($message) . '</div>';
	return;
}

/* Give this block instance a stable wrapper ID and its theme classes. */
$block_id =
	isset($block['id'])
		? esc_attr($block['id'])
		: uniqid('block_');

$block_classes = block_classes();

/*
 * Build the section and optional heading now. The card list is inserted at
 * %%content%% after the query has produced its post IDs.
 */
ob_start();

if ($is_editor_preview) {
	echo '<div class="alphablock-editor-preview" style="position:relative;isolation:isolate;">';
}

echo "\n"
	. '<!-- alphablock: '
	. esc_html($block_values['header'])
	. ' '
	. esc_html($block_id)
	. ' -->'
	. "\n";

printf(
	'<div id="alphablock-%1$s" class="section-wrapper %2$s"%3$s>'
	. "\n"
	. '  <div class="section-inner-wrapper">'
	. "\n",
	esc_attr($block_id),
	esc_attr($block_classes),
	// Inert prevents links, forms and other card controls from acting in the editor.
	$is_editor_preview ? ' data-alphablock-preview="true" inert' : ''
);

if ($block_values['header'] !== '') {
	printf(
		'<%1$s%3$s>%2$s</%1$s>',
		$header_tag,
		esc_html($block_values['header']),
		$header_class !== '' ? ' class="' . esc_attr($header_class) . '"' : ''
	);
}

echo '<div class="' . ($is_list ? 'list-wrapper' : 'card-wrapper') . '">';
echo '%%content%%';
echo '</div>';
echo "  </div>\n";
echo "</div>\n";

echo "\n"
	. '<!-- /alphablock: '
	. esc_html($block_values['header'])
	. ' '
	. esc_html($block_id)
	. ' -->'
	. "\n";

if ($is_editor_preview) {
	// Keep the overlay outside the inert content so clicks can select the block.
	// Translucent diagonal stripes mark the preview while keeping content visible.
	echo '<div class="alphablock-editor-preview-overlay" aria-hidden="true" style="position:absolute;inset:0;z-index:2147483647;background:repeating-linear-gradient(135deg,rgba(210,210,210,0.25) 0,rgba(210,210,210,0.25) 10px,rgba(245,245,245,0.15) 10px,rgba(245,245,245,0.15) 20px);pointer-events:auto;cursor:default;"></div></div>';
}

$wrapper = ob_get_clean();

/* Query construction uses normalized values after token resolution. */
require_once __DIR__ . '/args.php';
$query_plan = alphablock_build_args($block_values);
$total_posts = $block_values['total_posts'];

if ($query_plan['mode'] === 'build') {
	$total_posts = $total_posts === -1 ? -1 : max(0, $total_posts);
	/* Manual inclusions have first priority and consume the waterfall quota. */
	$pids = [];
	if ($total_posts !== 0 && $block_values['include_posts']) {
		$manual_ids = array_values(array_diff($block_values['include_posts'], $block_values['exclude_posts']));
		if ($manual_ids) {
			$args = [
				'post__in' => $manual_ids,
				'post_type' => array_values(array_unique(array_filter(array_map('get_post_type', $manual_ids)))),
				'post_status' => 'publish',
				'posts_per_page' => $total_posts === -1 ? -1 : max(0, $total_posts),
				'orderby' => 'post__in', 'fields' => 'ids', 'suppress_filters' => false,
			];
			if ($block_values['debug'] === 1) {
				pre_dump($args);
			}
			$pids = get_posts($args);
		}
	}
	foreach ($query_plan['steps'] as $condition) {
		$gap = $total_posts === -1 ? -1 : max(0, $total_posts - count($pids));
		if ($gap === 0) {
			break;
		}
		$args = alphablock_build_step_args($query_plan['args'], $condition, $gap, $pids);
		if ($args === null) {
			continue;
		}
		if ($block_values['debug'] === 1) {
			pre_dump($args);
		}
		$posts = get_posts($args);
		foreach ($posts as $selected_post) {
			if (!in_array($selected_post->ID, $pids, true)) {
				$pids[] = $selected_post->ID;
			}
			if ($total_posts !== -1 && count($pids) >= max(0, $total_posts)) {
				break;
			}
		}
	}
} else {
	/* Preserve 3.2.1 sorting, limiting and additive inclusions in existing modes. */
	$args = $query_plan['args'];
	if ($block_values['debug'] === 1) {
		pre_dump($args);
	}
	$posts = $query_plan['empty'] ? [] : get_posts($args);
	if ($block_values['order_by'] === 'rand') {
		shuffle($posts);
	}
	$max_posts = $total_posts === -1 ? count($posts) : max(0, $total_posts);
	$pids = array_map(static function ($queried_post) {
		return $queried_post->ID;
	}, array_slice($posts, 0, $max_posts));
	if (!empty($block_values['include_posts'])) {
		$pids = array_values(array_unique(array_merge($pids, $block_values['include_posts'])));
	}
}

/* No-results guidance is editor-only; live empty output remains unchanged. */
if ($is_editor_preview && !array_filter($pids, static function ($pid) {
	return get_post_status($pid) === 'publish';
})) {
	echo str_replace('%%content%%', '<p class="block-meta" role="status">AlphaBlock: no published posts match these settings.</p>', $wrapper);
	return;
}

/* List rendering shares post selection, but does not use card templates/layouts. */
if ($is_list) {
	$class_attribute = static function ($classes) {
		return $classes !== '' ? ' class="' . esc_attr($classes) . '"' : '';
	};
	$ul_attributes = $class_attribute($block_values['list_ul_class']);
	$li_attributes = $class_attribute($block_values['list_li_class']);
	$a_attributes = $class_attribute($block_values['list_a_class']);
	$icon = '';
	if ($block_values['list_icon'] !== '') {
		$ul_attributes .= ' style="list-style:none;"';
		$icon = '<i class="' . esc_attr($block_values['list_icon']) . '" aria-hidden="true"></i> ';
	}
	$content = '<ul' . $ul_attributes . '>';
	foreach ($pids as $pid) {
		// Match Magic Card's published-only visibility for manual inclusions too.
		if (get_post_status($pid) !== 'publish') {
			continue;
		}
		$url = get_permalink($pid);
		if (!$url) {
			continue;
		}
		$content .= '<li' . $li_attributes . '>' . $icon
			. '<a href="' . esc_url($url) . '"' . $a_attributes . '>'
			. esc_html(get_the_title($pid)) . '</a></li>';
	}
	$content .= '</ul>';
	// Callback replacement preserves literal dollar signs in titles/classes.
	echo preg_replace_callback('/%%content%%/', static function () use ($content) {
		return $content;
	}, $wrapper, 1);
	return;
}

/* Convert desktop/mobile layout settings into CSS classes and row width. */
$all_in_one_row = $block_values['posts_per_row'] === -1;
// Count the final list, including manual selections, before carousel copies.
$per = $all_in_one_row ? max(1, count($pids)) : $block_values['posts_per_row'];

$layout_lg = strtolower(
	trim(
		(string) (
			$block_values['layout']
				?: 'wrap'
		)
	)
);

$layout_sm = strtolower(
	trim(
		(string) (
			$block_values['mobile_layout']
				?: 'wrap'
		)
	)
);

if (
	!$all_in_one_row &&
	($layout_lg !== 'wrap' || $layout_sm !== 'wrap')
) {
	$per += 0.2;
}

$classes =
	'card-row card-layout-'
	. sanitize_html_class($layout_lg)
	. '-lg card-layout-'
	. sanitize_html_class($layout_sm)
	. '-sm';

$style =
	'style="--per-row:'
	. esc_attr($per)
	. ';"';

/* Render each selected post with the chosen Magic Card template. */
$one = '';

if ($card_slug !== '') {
	foreach ($pids as $pid) {
		$one .=
			'<li class="card-item">'
			. Magic_Card::get_card(
				$card_slug,
				$pid
			)
			. '</li>';
	}
}

$needs_carousel =
	$layout_sm === 'carousel' ||
	$layout_lg === 'carousel';

/* Carousel layouts repeat items so the theme can scroll continuously. */
$duplicates = '';

if (
	$needs_carousel &&
	$card_slug !== ''
) {
	for ($copy = 0; $copy < 2; $copy++) {
		foreach ($pids as $pid) {
			$duplicates .=
				'<li class="card-item card-dup">'
				. Magic_Card::get_card(
					$card_slug,
					$pid
				)
				. '</li>';
		}
	}
}

/* Replace the placeholder in the wrapper with the completed card list. */
$content =
	'<ul class="'
	. esc_attr($classes)
	. '" '
	. $style
	. '>'
	. $one
	. $duplicates
	. '</ul>';

echo preg_replace(
	'/%%content%%/',
	$content,
	$wrapper,
	1
);