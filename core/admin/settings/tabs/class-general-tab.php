<?php

namespace AdPresso\Admin\Settings\Tabs;

use AdPresso\Constants;
use AdPresso\Infrastructure\Util;

defined( 'ABSPATH' ) || exit;

/**
 * General Settings Tab for AdPresso.
 */
class GeneralTab extends AbstractSettingsTab {

	public function get_id(): string {
		return 'general';
	}

	public function get_title(): string {
		return __( 'General', 'adpresso' );
	}

	/**
	 * Move the general tab to a higher order.
	 *
	 * @return int
	 */
	public function get_order(): int {
		return 100;
	}

	public function get_sections(): array {
		return [
			'output'   => [
				'title'          => __( 'Layout / Output', 'adpresso' ),
				'description'    => '',
				'controlled_by'  => '',
				'initially_open' => true,
			],
			'admin'    => [
				'title'          => __( 'Admin', 'adpresso' ),
				'description'    => '',
				'controlled_by'  => '',
				'initially_open' => true,
			],
			'delete'   => [
				'title'          => __( 'Uninstall', 'adpresso' ),
				'description'    => '',
				'controlled_by'  => '',
				'initially_open' => true,
			],
			'disable'  => [
				'title'          => __( 'Global Disable/Enable', 'adpresso' ),
				'description'    => '',
				'controlled_by'  => '',
				'initially_open' => true,
			],
			//			'revisions' => [
			//				'title' => __( 'Revisionen', 'adpresso' ),
			//				'description' => '',
			//				'controlled_by' => '',
			//				'initially_open' => true
			//				],
			'ad_label' => [
				'title'          => __( 'Ad Label', 'adpresso' ),
				'description'    => '',
				'controlled_by'  => 'ad_label',
				'initially_open' => true,
			],
		];
	}

	protected function define_options(): array {
		return [
			// Output section
			'frontend_prefix'             => [
				'section' => 'output',
				'label'   => __( 'Frontend ID/Class Prefix', 'adpresso' ),
				'type'    => 'text',
				'default' => Util::build_frontend_prefix(),
				'description' => __( 'This prefix is a unique identifier at the beginning of the class and id attributes for all AdPresso elements on your website´s front end. By default, the prefix is based on the first five characters of your website´s domain.', 'adpresso' ),
			],
			// Output section
			'target_blank'                => [
				'section'       => 'output',
				'label'         => __( 'Open links in a new window', 'adpresso' ),
				'type'          => 'checkbox',
				'sanitize_type' => 'uint',
				'default'       => '0',
			],
			// Output section
			'add_nofollow'                => [
				'section'       => 'output',
				'label'         => __( 'Add rel="nofollow" to programatically created links.', 'adpresso' ),
				'type'          => 'checkbox',
				'sanitize_type' => 'uint',
				'default'       => '1',
			],
			// Output section
			'add_sponsored'                => [
				'section'       => 'output',
				'label'         => __( 'Add rel="sponsored" to programatically created links.', 'adpresso' ),
				'type'          => 'checkbox',
				'sanitize_type' => 'uint',
				'default'       => '0',
			],
			// Output section
			// TODO: Move level limitation to the placements.
//			'disable_level_limitation'    => [
//				'section'       => 'output',
//				'label'         => __( 'Disable level limitation', 'adpresso' ),
//				'type'          => 'checkbox',
//				'sanitize_type' => 'uint',
//				'default'       => '0',
//				'description'   => __( 'AdPresso ignores paragraphs and other elements in containers when injecting ads into the post content. Check this option to ignore this limitation and ads might show up again.', 'adpresso' ),
//			],
			'disable_admin_notifications' => [
				'section'       => 'admin',
				'label'         => __( 'Disable admin bar items', 'adpresso' ),
				'type'          => 'checkbox',
				'sanitize_type' => 'uint',
				'default'       => '0',
				'description'   => __( 'Remove AdPresso items from admin bar.', 'adpresso' ),
			],
			'uninstall_delete_data'       => [
				'section'       => 'delete',
				'label'         => __( 'Delete data when uninstalling', 'adpresso' ),
				'type'          => 'checkbox',
				'sanitize_type' => 'uint',
				'default'       => '0',
				'description'   => __( 'Delete all AdPresso data when the plugin is removed.', 'adpresso' ),
			],

			'uninstall_delete_media' => [
				'section'       => 'delete',
				'label'         => __( 'Delete media that was assigned to ads', 'adpresso' ),
				'type'          => 'checkbox',
				'sanitize_type' => 'uint',
				'default'       => '0',
				'description'   => __( 'Delete all images and HTML5 files that were assigned to ads when the plugin is removed.', 'adpresso' ),
			],
			// Disable Section
			'disable_all'            => [
				'section'       => 'disable',
				'label'         => __( 'Disable all ads in frontend', 'adpresso' ),
				'type'          => 'checkbox',
				'sanitize_type' => 'uint',
				'default'       => '0',
				'description'   => __( 'Use this option to disable all ads in the frontend, but still be able to use the plugin.', 'adpresso' ),
			],

			'disable_404' => [
				'section'       => 'disable',
				'label'         => __( 'Disable ads on 404 error pages', 'adpresso' ),
				'type'          => 'checkbox',
				'sanitize_type' => 'uint',
				'default'       => '0',
				'description'   => __( 'Use this option to disable all ads on 404 error pages.', 'adpresso' ),
			],

			'disable_post_type' => [
				'section'       => 'disable',
				'label'         => __( 'Enable ads for post types', 'adpresso' ),
				'type'          => 'select',
				'sanitize_type' => 'array:key',
				'multiple'      => true,
				'default'       => array_keys( get_post_types(
					[
						'public'             => true,
						'publicly_queryable' => true,
					],
					'objects',
					'or'
				) ),
				'options'       => array_reduce(
					get_post_types(
						[
							'public'             => true,
							'publicly_queryable' => true,
						],
						'objects',
						'or'
					),
					function( $carry, $post_type ) {
						$carry[ $post_type->name ] = $post_type->label;
						return $carry;
					},
					[]
				),
				'description'   => __( 'e.g. archive pages like categories, tags, authors, front page (if a list)', 'adpresso' ),
			],
			'disable_non_singular' => [
				'section'       => 'disable',
				'label'         => __( 'Disable ads on non-singular pages', 'adpresso' ),
				'type'          => 'select',
				'sanitize_type' => 'key',
				'multiple'      => true,
				'default'       => [ 'categories', 'tags', 'front_page', 'search_pages' ],
				'options'       => [
					'categories'   => __( 'Categories', 'adpresso' ),
					'tags'         => __( 'Tags', 'adpresso' ),
					'front_page'   => __( 'Front Page', 'adpresso' ),
					'search_pages' => __( 'Search Pages', 'adpresso' ),
				],
				'description'   => __( 'e.g. archive pages like categories, tags, authors, front page (if a list)', 'adpresso' ),
			],
			// TODO: Move to the placement
//			'disable_secondary_queries' => [
//				'section'       => 'disable',
//				'label'         => __( 'Disable ads on secondary queries', 'adpresso' ),
//				'type'          => 'checkbox',
//				'sanitize_type' => 'uint',
//				'default'       => '0',
//				'description'   => __( 'Secondary queries are custom queries of posts outside the main query of a page. Try this option if you see ads injected on places where they shouldn’t appear.', 'adpresso' ),
//			],

			'disable_rss' => [
				'section'       => 'disable',
				'label'         => __( 'Disable ads in RSS Feed', 'adpresso' ),
				'type'          => 'checkbox',
				'sanitize_type' => 'uint',
				'default'       => '0',
				'description'   => __( 'Use this option to disable all ads in your RSS feeds.', 'adpresso' ),
			],

			'disable_rest'                               => [
				'section'       => 'disable',
				'label'         => __( 'Disable ads in REST API', 'adpresso' ),
				'type'          => 'checkbox',
				'sanitize_type' => 'uint',
				'default'       => '0',
				'description'   => __( 'Use this option to disable all ads in the REST API.', 'adpresso' ),
			],
			// Revision Section
			'revision_' . Constants::POST_TYPE_AD        => [
				'type'          => 'select',
				'sanitize_type' => 'key',
				'section'       => 'revisions',
				'label'         => __( 'Revisionen für Anzeigen', 'adpresso' ),
				'description'   => __( 'Steuert, ob und wie Revisionen für Anzeigen gespeichert werden.', 'adpresso' ),
				'default'       => 'none',
				'options'       => [
					'none'  => __( 'Keine Revisionen speichern', 'adpresso' ),
					'light' => __( 'Nur Titel und Inhalt speichern', 'adpresso' ),
					'full'  => __( 'Alle Felder und Metadaten speichern', 'adpresso' ),
				],
			],
			'revision_' . Constants::POST_TYPE_PLACEMENT => [
				'type'          => 'select',
				'sanitize_type' => 'key',
				'section'       => 'revisions',
				'label'         => __( 'Revisionen für Placements', 'adpresso' ),
				'description'   => __( 'Steuert die Revisionen für Platzierungen.', 'adpresso' ),
				'default'       => 'none',
				'options'       => [
					'none' => __( 'Keine Revisionen speichern', 'adpresso' ),
					'full' => __( 'Alle Felder und Metadaten speichern', 'adpresso' ),
				],
			],
			'revision_' . Constants::POST_TYPE_GROUP     => [
				'type'          => 'select',
				'sanitize_type' => 'key',
				'section'       => 'revisions',
				'label'         => __( 'Revisionen für Gruppen', 'adpresso' ),
				'description'   => __( 'Steuert die Revisionen für Anzeigen-Gruppen.', 'adpresso' ),
				'default'       => 'none',
				'options'       => [
					'none' => __( 'Keine Revisionen speichern', 'adpresso' ),
					'full' => __( 'Alle Felder und Metadaten speichern', 'adpresso' ),
				],
			],
			'ad_label'                                   => [
				'section'       => 'ad_label',
				'label'         => __( 'Enable Ad Label', 'adpresso' ),
				'type'          => 'checkbox',
				'sanitize_type' => 'uint',
				'default'       => '0',
			],
			'ad_label_text'                              => [
				'section'       => 'ad_label',
				'label'         => __( 'Global Ad Label Text', 'adpresso' ),
				'type'          => 'text',
				'sanitize_type' => 'kses_post',
				'default'       => 'Advertisement',
				//				'depends_on' => [
				//					[
				//						'field_id' => 'ad_label',
				//						'operator' => 'is',
				//						'value'    => '1'
				//					]
				//				]
			],
			'ad_label_allow_html'                        => [
				'section'       => 'ad_label',
				'label'         => __( 'Allow HTML in label', 'adpresso' ),
				'type'          => 'checkbox',
				'sanitize_type' => 'uint',
				'default'       => '0',
				//				'depends_on' => [
				//					[
				//						'field_id' => 'ad_label',
				//						'operator' => 'is',
				//						'value'    => '1'
				//					]
				//				]
			],
		];
	}
}
