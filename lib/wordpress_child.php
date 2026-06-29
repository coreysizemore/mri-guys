<?php
/**
 * SECTION 1: ASSETS & PERFORMANCE
 */

// Enqueue styles and scripts for the parent theme, child theme, and third-party plugins.
function pasternack_scripts() {
	wp_enqueue_script('jquery');

	wp_enqueue_style('fancybox', 'https://cdn.jsdelivr.net/npm/@fancyapps/ui@6.0/dist/fancybox/fancybox.css', array(), '6.0.0');
	wp_enqueue_script('fancybox', 'https://cdn.jsdelivr.net/npm/@fancyapps/ui@6.0/dist/fancybox/fancybox.umd.js', array('jquery'), '6.0.0', array('strategy' => 'defer', 'in_footer' => true));

	wp_enqueue_style('pasternack-parent', get_template_directory_uri() . '/style.css', array(), '2.1.5');
	wp_enqueue_style('pasternack-child', get_stylesheet_directory_uri() . '/style.css', array('pasternack-parent'), '1.0.1');

	wp_enqueue_script('pasternack-parent', get_template_directory_uri() . '/js/scripts.min.js', array('jquery'), '2.1.5', array('strategy' => 'defer', 'in_footer' => true));
	wp_enqueue_script('pasternack-child', get_stylesheet_directory_uri() . '/js/custom.min.js', array('pasternack-parent'), '1.0.1', array('strategy' => 'defer', 'in_footer' => true));
}
add_action('wp_enqueue_scripts', 'pasternack_scripts', 99);

// Convert non-critical plugin stylesheets to load asynchronously.
function pasternack_make_css_async($tag, $handle) {
	$non_critical = array('fancybox');

	if (in_array($handle, $non_critical)) {
		return str_replace("rel='stylesheet'", "rel='preload' as='style' onload=\"this.onload=null;this.rel='stylesheet'\"", $tag);
	}
	return $tag;
}
add_filter('style_loader_tag', 'pasternack_make_css_async', 10, 2);

// Force core jQuery scripts to use the defer attribute.
function pasternack_force_defer($tag, $handle) {
	$scripts_to_defer = array('jquery', 'jquery-core');
	if (in_array($handle, $scripts_to_defer)) {
		return str_replace(' src', ' defer src', $tag);
	}
	return $tag;
}
add_filter('script_loader_tag', 'pasternack_force_defer', 10, 2);

// Remove the redundant jQuery Migrate script dependency from the front end.
function remove_jquery_migrate($scripts) {
	if (!is_admin() && isset($scripts->registered['jquery'])) {
		$script = $scripts->registered['jquery'];
		if ($script->deps) {
			$script->deps = array_diff($script->deps, array('jquery-migrate'));
		}
	}
}
add_action('wp_default_scripts', 'remove_jquery_migrate');


/**
 * SECTION 2: ACF FIELD CUSTOMIZATION
 */

// Dynamically populate an ACF select field with sorted, unique words extracted from an Options Page repeater.
function populate_select_with_unique_words( $field ) {
	$field['choices'] = array();
	$field['choices']['none'] = 'None';
	$all_words = array();

	if ( have_rows('business_information', 'option') ) {
		while ( have_rows('business_information', 'option') ) {
			the_row();
			$lid = get_sub_field('location_id');

			if ( $lid ) {
				$words = explode(' ', strtolower(trim($lid)));
				$all_words = array_merge($all_words, $words);
			}
		}
	}

	$unique_words = array_unique(array_filter($all_words));
	sort($unique_words);

	foreach ( $unique_words as $word ) {
		$field['choices'][$word] = ucfirst($word);
	}
	return $field;
}
add_filter('acf/load_field/name=fill_location_id', 'populate_select_with_unique_words');

// Enqueue specific stylesheets to format custom ACF blocks within the Gutenberg block editor.
function my_acf_block_assets() {
	wp_enqueue_style('my-acf-block-editor-style', get_template_directory_uri() . '/css/acf-block-editor.css', array(), '1.0');
}
add_action('enqueue_block_editor_assets', 'my_acf_block_assets');

// Enqueue custom stylesheets to clean up or style the admin back end on ACF options pages.
function my_acf_options_styles() {
	wp_enqueue_style('my-acf-options-styles', get_template_directory_uri() . '/css/acf-options-styles.css');
}
add_action('admin_enqueue_scripts', 'my_acf_options_styles');


/**
 * SECTION 3: USER ROLES & DASHBOARD CUSTOMIZATION
 */

// Register the custom 'Alerts Manager' user role and grant necessary capabilities to higher-level roles.
function register_custom_acf_user_role() {

	if (!get_role('alerts_manager')) {
		add_role(
			'alerts_manager',
			__('Alerts Manager'),
			array(
				'read'                     => true,
				'manage_local_acf_options' => true,
			)
		);
	}

	$admin = get_role('administrator');
	if ($admin && !$admin->has_cap('manage_local_acf_options')) {
		$admin->add_cap('manage_local_acf_options');
	}

	$editor = get_role('editor');
	if ($editor && !$editor->has_cap('manage_local_acf_options')) {
		$editor->add_cap('manage_local_acf_options');
	}
}
add_action('init', 'register_custom_acf_user_role');

// Hide the primary Dashboard homepage for users with the custom Alerts role.
function clean_dashboard_menu_for_custom_role() {
	if (current_user_can('manage_local_acf_options') && !current_user_can('manage_options')) {
		remove_menu_page('index.php');
	}
}
add_action('admin_menu', 'clean_dashboard_menu_for_custom_role', 999);

// Redirect the custom role away from index.php to the designated global alerts configuration page.
function redirect_custom_role_dashboard() {
	if (is_admin() && !defined('DOING_AJAX')) {
		if (current_user_can('manage_local_acf_options') && !current_user_can('manage_options')) {
			global $pagenow;
			if ($pagenow == 'index.php') {
				wp_safe_redirect(admin_url('admin.php?page=global-alerts'));
				exit;
			}
		}
	}
}
add_action('admin_init', 'redirect_custom_role_dashboard');

// Route users with the custom alerts manager role straight to the global alerts page immediately upon login.
function custom_login_redirect($redirect_to, $request, $user) {
	if (isset($user->roles) && is_array($user->roles)) {
		if (in_array('alerts_manager', $user->roles)) {
			return admin_url('admin.php?page=global-alerts');
		}
	}
	return $redirect_to;
}
add_filter('login_redirect', 'custom_login_redirect', 10, 3);

// Inject a quick-access shortcut for the global alerts admin page into the front-end and back-end admin toolbars.
function add_acf_links_to_admin_bar_global() {
	global $wp_admin_bar;

	if (is_user_logged_in()) {
		$wp_admin_bar->add_node(array(
			'id'    => 'site-management-links',
			'title' => '<span class="ab-icon dashicons dashicons-megaphone"></span><span class="ab-label">Global Alerts</span>',
			'href'  => admin_url('admin.php?page=global-alerts'),
		));
	}
}
add_action('wp_before_admin_bar_render', 'add_acf_links_to_admin_bar_global', 999);

/**
 * Intercepts requests from AI agents requesting Markdown via the Accept header,
 * converting the singular post/page content from HTML into clean text/markdown.
 */
function handle_agent_markdown_negotiation() {
	if (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'text/markdown') !== false) {
		if (is_singular()) {
			global $post;

			header('Content-Type: text/markdown; charset=UTF-8');

			$markdown  = "# " . get_the_title() . "\n\n";
			$content = apply_filters('the_content', $post->post_content);
			$content = strip_tags($content, '<h1><h2><h3><h4><h5><h6><p><ul><ol><li><strong><em><a>');

			$content = preg_replace('/<h[1-6]>(.*?)<\/h[1-6]>/i', "\n## $1\n", $content);
			$content = preg_replace('/<p>(.*?)<\/p>/i', "\n$1\n", $content);
			$content = preg_replace('/<strong>(.*?)<\/strong>/i', "**$1**", $content);
			$content = preg_replace('/<em>(.*?)<\/em>/i', "*$1*", $content);
			$content = preg_replace('/<a href="(.*?)">(.*?)<\/a>/i', "[$2]($1)", $content);
			$content = html_entity_decode(strip_tags($content));

			$markdown .= $content;

			$estimated_tokens = ceil(strlen($markdown) / 4);
			header("x-markdown-tokens: $estimated_tokens");

			echo $markdown;
			exit;
		}
	}
}
add_action('template_redirect', 'handle_agent_markdown_negotiation', 1);