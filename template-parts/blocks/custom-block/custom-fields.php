<?php

	// Custom Block Registration

	function acf_custom_block() {

		if( function_exists('acf_register_block') ) {

			acf_register_block(array(
				'name'				=> 'custom-block',
				'title'				=> __('ACF Child: Custom Block'),
				'description'		=> __('A custom ACF block designed to function at the child theme level.'),
				'render_template'	=> 'template-parts/blocks/custom-block/custom-block.php',
				'category'			=> 'layout',
				'icon'				=> 'block-default',
				'keywords'			=> array( 'custom' ),
				'mode' 				=> 'edit',
			));
		}
	}

	add_action('acf/init', 'acf_custom_block');

	// Custom Block ACF Fields

?>