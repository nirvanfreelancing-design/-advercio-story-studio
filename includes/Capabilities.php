<?php
/**
 * Capabilities and roles.
 *
 * @package Advercio\StoryStudio
 */

namespace Advercio\StoryStudio;

/**
 * Custom capabilities. Existing WordPress roles are only extended (never
 * replaced); everything added here is removed again on uninstall.
 */
final class Capabilities {

	public const VIEW             = 'ass_access_studio';
	public const CREATE_STORIES   = 'ass_create_stories';
	public const PUBLISH_STORIES  = 'ass_publish_stories';
	public const DESIGN_TEMPLATES = 'ass_design_templates';
	public const MANAGE_TEMPLATES = 'ass_manage_templates';
	public const IMPORT_TEMPLATES = 'ass_import_templates';
	public const MANAGE_SETTINGS  = 'ass_manage_settings';

	/**
	 * All custom capabilities.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array( self::VIEW, self::CREATE_STORIES, self::PUBLISH_STORIES, self::DESIGN_TEMPLATES, self::MANAGE_TEMPLATES, self::IMPORT_TEMPLATES, self::MANAGE_SETTINGS );
	}

	/**
	 * Capabilities granted to each role.
	 *
	 * Designers can build and import templates but cannot publish stories.
	 * Reporters can draft stories but cannot change templates or publish.
	 *
	 * @return array<string, string[]>
	 */
	public static function matrix(): array {
		return array(
			'administrator'       => self::all(),
			'ass_managing_editor' => array( self::VIEW, self::CREATE_STORIES, self::PUBLISH_STORIES, self::DESIGN_TEMPLATES, self::MANAGE_TEMPLATES, self::IMPORT_TEMPLATES ),
			'editor'              => array( self::VIEW, self::CREATE_STORIES, self::PUBLISH_STORIES ),
			'author'              => array( self::VIEW, self::CREATE_STORIES ),
			'ass_reporter'        => array( self::VIEW, self::CREATE_STORIES ),
			'ass_designer'        => array( self::VIEW, self::DESIGN_TEMPLATES, self::IMPORT_TEMPLATES ),
		);
	}

	/**
	 * New roles added by the plugin with their WordPress core capabilities.
	 *
	 * @return array<string, array{label: string, caps: array<string, bool>}>
	 */
	public static function roles(): array {
		return array(
			'ass_managing_editor' => array(
				'label' => 'Managing Editor (Story Studio)',
				'caps'  => array(
					'read'                   => true,
					'upload_files'           => true,
					'edit_posts'             => true,
					'edit_others_posts'      => true,
					'edit_published_posts'   => true,
					'publish_posts'          => true,
					'edit_pages'             => true,
					'edit_others_pages'      => true,
					'edit_published_pages'   => true,
					'publish_pages'          => true,
					'delete_posts'           => true,
					'manage_categories'      => true,
					'read_private_posts'     => true,
				),
			),
			'ass_reporter'        => array(
				'label' => 'Reporter (Story Studio)',
				'caps'  => array(
					'read'         => true,
					'upload_files' => true,
					'edit_posts'   => true,
					'delete_posts' => true,
				),
			),
			'ass_designer'        => array(
				'label' => 'Designer (Story Studio)',
				'caps'  => array(
					'read'         => true,
					'upload_files' => true,
				),
			),
		);
	}

	/**
	 * Add roles and capabilities (activation / upgrade).
	 */
	public static function install(): void {
		if ( ! function_exists( 'add_role' ) ) {
			return;
		}
		foreach ( self::roles() as $role => $def ) {
			if ( null === get_role( $role ) ) {
				add_role( $role, $def['label'], $def['caps'] );
			}
		}
		foreach ( self::matrix() as $role_name => $caps ) {
			$role = get_role( $role_name );
			if ( null === $role ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				$role->add_cap( $cap );
			}
		}
	}

	/**
	 * Remove roles and capabilities (uninstall only).
	 */
	public static function uninstall(): void {
		if ( ! function_exists( 'wp_roles' ) ) {
			return;
		}
		foreach ( array_keys( self::roles() ) as $role ) {
			remove_role( $role );
		}
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( self::all() as $cap ) {
				$role->remove_cap( $cap );
			}
		}
	}

	/**
	 * Whether a role is granted a capability by the default matrix.
	 *
	 * @param string $role Role.
	 * @param string $cap Capability.
	 */
	public static function role_has( string $role, string $cap ): bool {
		return in_array( $cap, self::matrix()[ $role ] ?? array(), true );
	}
}
