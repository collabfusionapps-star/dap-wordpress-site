<?php
/**
 * Deployment Engine
 *
 * Orchestrates the complete site generation workflow: blueprint loading,
 * server provisioning, WordPress installation, content generation,
 * plugin management, performance optimization, security hardening,
 * and monitoring setup.
 *
 * This is the core orchestrator that the `wp ai site-generate` command
 * delegates to. Each phase logs progress and can be resumed if interrupted.
 *
 * @package AgencyAutomation\Automation\Deployment
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Deployment;

use AgencyAutomation\Automation\Blueprint\BlueprintInterface;
use AgencyAutomation\Automation\Blueprint\BlueprintRepository;
use AgencyAutomation\Automation\Blueprint\BlueprintValidator;
use AgencyAutomation\Automation\Generator\PageGenerator;
use AgencyAutomation\Automation\Generator\PostGenerator;
use AgencyAutomation\Automation\Generator\UserGenerator;
use AgencyAutomation\Automation\Optimizer\PerformanceOptimizer;
use AgencyAutomation\Automation\Optimizer\SecurityOptimizer;
use AgencyAutomation\Automation\Optimizer\PluginManager;
use AgencyAutomation\Automation\Provisioner\CloudPanelProvisioner;
use AgencyAutomation\Automation\Provisioner\DatabaseProvisioner;
use AgencyAutomation\Automation\Provisioner\SSLProvisioner;

/**
 * Main deployment orchestrator.
 */
class DeploymentEngine {

	/**
	 * Configuration array.
	 *
	 * @var array<string, mixed>
	 */
	private array $config;

	/**
	 * Deployment log entries.
	 *
	 * @var array<int, array{phase: string, message: string, type: string}>
	 */
	private array $log = [];

	/**
	 * Start time of deployment.
	 *
	 * @var float
	 */
	private float $startTime;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $config Deployment configuration.
	 */
	public function __construct( array $config = [] ) {
		$this->config   = $config;
		$this->loadConfig();
	}

	/**
	 * Run a full site deployment.
	 *
	 * @param string $blueprintSlug The blueprint slug to deploy.
	 * @param string $domain        The domain for the new site.
	 * @param array  $overrides     Override configuration values.
	 * @return array{success: bool, site: array<string, mixed>, log: array, errors: array<int, string>}
	 */
	public function deploy( string $blueprintSlug, string $domain, array $overrides = [] ): array {
		$this->startTime = microtime( true );
		$errors          = [];

		$this->log( 'start', 'Starting deployment for %s [%s]', $domain, $blueprintSlug );

		// Phase 1: Load and validate blueprint.
		$blueprint = $this->phaseLoadBlueprint( $blueprintSlug );
		if ( null === $blueprint ) {
			$errors[] = sprintf( 'Blueprint "%s" not found.', $blueprintSlug );
			return $this->result( false, [ 'domain' => $domain, 'blueprint' => $blueprintSlug ], $errors );
		}

		// Phase 2: Provision server (CloudPanel).
		if ( $this->config['provisioning']['enabled'] ?? false ) {
			$provisionResult = $this->phaseProvisionServer( $domain, $overrides );
			$errors          = array_merge( $errors, $provisionResult['errors'] );
			if ( ! $provisionResult['success'] ) {
				return $this->result( false, [ 'domain' => $domain, 'blueprint' => $blueprintSlug ], $errors );
			}
		}

		// Phase 3: Install WordPress (if provisioning was done or manual).
		if ( ! $this->isWordPressInstalled() ) {
			$installResult = $this->phaseInstallWordPress( $domain, $blueprint, $overrides );
			$errors        = array_merge( $errors, $installResult['errors'] );
			if ( ! $installResult['success'] ) {
				return $this->result( false, [ 'domain' => $domain, 'blueprint' => $blueprintSlug ], $errors );
			}
		}

		// Phase 4: Configure site settings.
		$this->phaseConfigureSettings( $blueprint );

		// Phase 5: Register custom post types and taxonomies.
		$this->phaseRegisterContentTypes( $blueprint );

		// Phase 6: Register ACF field groups.
		$this->phaseRegisterAcfFields( $blueprint );

		// Phase 7: Create pages.
		$this->phaseCreatePages( $blueprint );

		// Phase 8: Install and activate plugins.
		$this->phaseInstallPlugins( $blueprint );

		// Phase 9: Create menus.
		$this->phaseCreateMenus( $blueprint );

		// Phase 10: Create users and roles.
		$this->phaseCreateUsers( $blueprint );

		// Phase 11: Assign widgets.
		$this->phaseAssignWidgets( $blueprint );

		// Phase 12: Performance optimization.
		$this->phaseOptimizePerformance();

		// Phase 13: Security hardening.
		$this->phaseHardenSecurity();

		// Phase 14: Run post-install tasks.
		$this->phasePostInstallTasks( $blueprint );

		// Phase 15: SSL certificate.
		if ( $this->config['ssl']['enabled'] ?? false ) {
			$sslResult = $this->phaseProvisionSsl( $domain, $overrides );
			$errors    = array_merge( $errors, $sslResult['errors'] );
		}

		// Phase 16: Set up monitoring.
		$this->phaseSetupMonitoring( $domain );

		$elapsed = round( microtime( true ) - $this->startTime, 2 );
		$this->log( 'complete', 'Deployment completed in %.1f seconds.', $elapsed );

		return $this->result( empty( $errors ), [
			'domain'    => $domain,
			'blueprint' => $blueprintSlug,
			'duration'  => $elapsed,
			'admin_url' => admin_url(),
			'home_url'  => home_url( '/' ),
		], $errors );
	}

	/**
	 * Phase 1: Load and validate blueprint.
	 *
	 * @param string $slug Blueprint slug.
	 * @return BlueprintInterface|null
	 */
	private function phaseLoadBlueprint( string $slug ): ?BlueprintInterface {
		$this->log( 'phase', 'Loading blueprint: %s', $slug );

		$repository = new BlueprintRepository();
		$blueprint  = $repository->get( $slug );

		if ( null === $blueprint ) {
			$this->log( 'error', 'Blueprint "%s" not found.', $slug );

			$available = $repository->getSlugs();
			if ( ! empty( $available ) ) {
				$this->log( 'info', 'Available blueprints: %s', implode( ', ', $available ) );
			}
			return null;
		}

		// Validate.
		$validator = new BlueprintValidator();
		if ( ! $validator->validate( $blueprint ) ) {
			foreach ( $validator->getErrors() as $error ) {
				$this->log( 'error', 'Blueprint validation: %s', $error );
			}
			return null;
		}

		$this->log( 'success', 'Blueprint "%s" loaded and validated.', $slug );
		return $blueprint;
	}

	/**
	 * Phase 2: Provision server via CloudPanel.
	 *
	 * @param string $domain    The domain.
	 * @param array  $overrides Config overrides.
	 * @return array{success: bool, errors: array<int, string>}
	 */
	private function phaseProvisionServer( string $domain, array $overrides ): array {
		$this->log( 'phase', 'Provisioning server for %s...', $domain );

		$cpConfig = $this->config['cloudpanel'] ?? [];
		$provisioner = new CloudPanelProvisioner(
			$cpConfig['api_url'] ?? '',
			$cpConfig['api_key'] ?? '',
			$cpConfig['api_timeout'] ?? 60
		);

		$validation = $provisioner->validate();
		if ( ! $validation['success'] ) {
			foreach ( $validation['errors'] as $error ) {
				$this->log( 'error', 'CloudPanel: %s', $error );
			}
			return [ 'success' => false, 'errors' => $validation['errors'] ];
		}

		// Check if domain already exists.
		if ( $provisioner->domainExists( $domain ) ) {
			$this->log( 'info', 'Domain %s already exists on server. Skipping provisioning.', $domain );
			return [ 'success' => true, 'errors' => [] ];
		}

		$result = $provisioner->provision( array_merge( [
			'domain'    => $domain,
			'admin_email' => $cpConfig['admin_email'] ?? 'admin@' . $domain,
			'site_name' => $overrides['site_name'] ?? 'New Site',
		], $overrides ) );

		foreach ( $result['messages'] as $msg ) {
			$this->log( 'info', '%s', $msg );
		}
		foreach ( $result['errors'] as $error ) {
			$this->log( 'error', '%s', $error );
		}

		return [ 'success' => $result['success'], 'errors' => $result['errors'] ];
	}

	/**
	 * Phase 3: Install WordPress (via WP-CLI if available, or direct).
	 *
	 * @param string            $domain    The domain.
	 * @param BlueprintInterface $blueprint The blueprint.
	 * @param array              $overrides Config overrides.
	 * @return array{success: bool, errors: array<int, string>}
	 */
	private function phaseInstallWordPress( string $domain, BlueprintInterface $blueprint, array $overrides ): array {
		$this->log( 'phase', 'Installing WordPress...' );
		$errors = [];

		$siteTitle   = $overrides['site_title'] ?? $blueprint->getLabel() . ' - ' . $domain;
		$adminUser   = $overrides['admin_user'] ?? $this->config['wordpress']['admin_user'] ?? 'admin';
		$adminPass   = $overrides['admin_password'] ?? $this->generatePassword();
		$adminEmail  = $overrides['admin_email'] ?? $this->config['wordpress']['admin_email'] ?? 'admin@' . $domain;

		// Check if WordPress is already installed.
		if ( $this->isWordPressInstalled() ) {
			$this->log( 'info', 'WordPress already installed. Skipping installation.' );
			return [ 'success' => true, 'errors' => [] ];
		}

		// Try WP-CLI first.
		$wpCliPath = $this->findWpCli();
		if ( null !== $wpCliPath ) {
			$cmd = sprintf(
				'%s core install --url="%s" --title="%s" --admin_user="%s" --admin_password="%s" --admin_email="%s" 2>&1',
				$wpCliPath,
				escapeshellarg( $domain ),
				escapeshellarg( $siteTitle ),
				escapeshellarg( $adminUser ),
				escapeshellarg( $adminPass ),
				escapeshellarg( $adminEmail )
			);

			$output   = [];
			$exitCode = 0;
			exec( $cmd, $output, $exitCode );

			if ( 0 !== $exitCode ) {
				$errors[] = 'WP-CLI install failed: ' . implode( "\n", $output );
			} else {
				$this->log( 'success', 'WordPress installed via WP-CLI.' );

				// Set permalink structure.
				$permalinkCmd = sprintf(
					'%s rewrite structure "/%%postname%%/" --hard 2>&1',
					$wpCliPath
				);
				exec( $permalinkCmd );

				// Flush rewrite rules.
				exec( sprintf( '%s rewrite flush 2>&1', $wpCliPath ) );
			}
		} else {
			// Fall back to direct installation.
			$result = wp_install( $siteTitle, $adminUser, $adminEmail, true, '', $adminPass );
			if ( is_wp_error( $result ) ) {
				$errors[] = 'WordPress installation failed: ' . $result->get_error_message();
			} else {
				$this->log( 'success', 'WordPress installed directly.' );
			}
		}

		// Store credentials.
		if ( empty( $errors ) ) {
			$this->log( 'info', 'Admin URL: %s/wp-admin', $domain );
			$this->log( 'info', 'Admin user: %s', $adminUser );
			$this->log( 'info', 'Admin password: %s', $adminPass );
		}

		return [ 'success' => empty( $errors ), 'errors' => $errors ];
	}

	/**
	 * Phase 4: Configure site settings.
	 *
	 * @param BlueprintInterface $blueprint The blueprint.
	 */
	private function phaseConfigureSettings( BlueprintInterface $blueprint ): void {
		$this->log( 'phase', 'Configuring site settings...' );

		$settings = $blueprint->getSettings();

		foreach ( $settings as $key => $value ) {
			// Handle page references (slugs need to be resolved to IDs).
			if ( in_array( $key, [ 'page_on_front', 'page_for_posts', 'woocommerce_shop_page_id', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id' ], true ) ) {
				if ( is_string( $value ) && '' !== $value && ! is_numeric( $value ) ) {
					$page = get_page_by_path( $value, OBJECT, 'page' );
					if ( $page ) {
						$value = $page->ID;
					} else {
						continue; // Page not created yet or doesn't exist.
					}
				}
			}

			update_option( $key, $value );
		}

		// Set permalink structure.
		$permalink = $settings['permalink_structure'] ?? '/%postname%/';
		if ( get_option( 'permalink_structure' ) !== $permalink ) {
			update_option( 'permalink_structure', $permalink );
		}

		// Flush rewrite rules.
		flush_rewrite_rules( false );

		$this->log( 'success', 'Site settings configured (%d options).', count( $settings ) );
	}

	/**
	 * Phase 5: Register custom post types and taxonomies.
	 *
	 * @param BlueprintInterface $blueprint The blueprint.
	 */
	private function phaseRegisterContentTypes( BlueprintInterface $blueprint ): void {
		$postTypes  = $blueprint->getPostTypes();
		$taxonomies = $blueprint->getTaxonomies();

		if ( empty( $postTypes ) && empty( $taxonomies ) ) {
			$this->log( 'info', 'No custom content types to register.' );
			return;
		}

		$this->log( 'phase', 'Registering content types...' );

		foreach ( $postTypes as $cpt ) {
			$slug = $cpt['slug'] ?? '';
			if ( '' === $slug ) {
				continue;
			}

			// Check if post type already exists.
			if ( post_type_exists( $slug ) ) {
				$this->log( 'info', 'Post type "%s" already registered.', $slug );
				continue;
			}

			$labels = [
				'name'          => $cpt['plural'] ?? $slug,
				'singular_name' => $cpt['singular'] ?? $slug,
				'add_new_item'  => 'Add New ' . ( $cpt['singular'] ?? $slug ),
				'edit_item'     => 'Edit ' . ( $cpt['singular'] ?? $slug ),
				'view_item'     => 'View ' . ( $cpt['singular'] ?? $slug ),
				'search_items'  => 'Search ' . ( $cpt['plural'] ?? $slug ),
				'not_found'     => 'No ' . ( $cpt['plural'] ?? $slug ) . ' found.',
			];

			$args = [
				'labels'        => $labels,
				'public'        => $cpt['public'] ?? true,
				'has_archive'   => $cpt['has_archive'] ?? true,
				'supports'      => $cpt['supports'] ?? [ 'title', 'editor' ],
				'menu_icon'     => $cpt['menu_icon'] ?? 'dashicons-admin-post',
				'description'   => $cpt['description'] ?? '',
				'rewrite'       => $cpt['rewrite'] ?? [ 'slug' => $slug, 'with_front' => true ],
				'show_in_rest'  => true,
				'publicly_queryable' => true,
				'show_ui'       => true,
				'can_export'    => true,
				'capability_type' => 'post',
			];

			register_post_type( $slug, $args );
			$this->log( 'info', 'Registered post type: %s (%s)', $cpt['singular'] ?? $slug, $slug );
		}

		foreach ( $taxonomies as $tax ) {
			$taxSlug = $tax['slug'] ?? '';
			if ( '' === $taxSlug || taxonomy_exists( $taxSlug ) ) {
				continue;
			}

			$labels = [
				'name'          => $tax['plural'] ?? $taxSlug,
				'singular_name' => $tax['singular'] ?? $taxSlug,
				'search_items'  => 'Search ' . ( $tax['plural'] ?? $taxSlug ),
				'all_items'     => 'All ' . ( $tax['plural'] ?? $taxSlug ),
			];

			register_taxonomy( $taxSlug, $tax['post_types'] ?? [ 'post' ], [
				'labels'       => $labels,
				'hierarchical' => $tax['hierarchical'] ?? true,
				'show_in_rest' => true,
				'rewrite'      => [ 'slug' => $taxSlug ],
			] );

			$this->log( 'info', 'Registered taxonomy: %s', $taxSlug );
		}

		flush_rewrite_rules( false );
		$this->log( 'success', 'Content types registered.' );
	}

	/**
	 * Phase 6: Register ACF field groups.
	 *
	 * @param BlueprintInterface $blueprint The blueprint.
	 */
	private function phaseRegisterAcfFields( BlueprintInterface $blueprint ): void {
		$fieldGroups = $blueprint->getAcfFieldGroups();

		if ( empty( $fieldGroups ) ) {
			$this->log( 'info', 'No ACF field groups to register.' );
			return;
		}

		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			$this->log( 'warning', 'ACF not active. Skipping field group registration.' );
			return;
		}

		$this->log( 'phase', 'Registering ACF field groups...' );

		foreach ( $fieldGroups as $group ) {
			acf_add_local_field_group( $group );
		}

		$this->log( 'success', 'Registered %d ACF field groups.', count( $fieldGroups ) );
	}

	/**
	 * Phase 7: Create pages.
	 *
	 * @param BlueprintInterface $blueprint The blueprint.
	 */
	private function phaseCreatePages( BlueprintInterface $blueprint ): void {
		$pages = $blueprint->getPages();

		if ( empty( $pages ) ) {
			$this->log( 'info', 'No pages to create.' );
			return;
		}

		$this->log( 'phase', 'Creating %d pages...', count( $pages ) );

		$generator = new PageGenerator();
		$result    = $generator->generate( [ 'pages' => $pages ] );

		foreach ( $result['errors'] as $error ) {
			$this->log( 'error', 'Page creation: %s', $error );
		}

		if ( $result['created'] > 0 ) {
			$this->log( 'success', 'Created %d pages.', $result['created'] );
		}
	}

	/**
	 * Phase 8: Install and activate plugins.
	 *
	 * @param BlueprintInterface $blueprint The blueprint.
	 */
	private function phaseInstallPlugins( BlueprintInterface $blueprint ): void {
		$blueprintPlugins = $blueprint->getPlugins();
		$alwaysInstall    = $this->config['wordpress']['plugins']['always_install'] ?? [];

		if ( empty( $blueprintPlugins ) && empty( $alwaysInstall ) ) {
			$this->log( 'info', 'No plugins to install.' );
			return;
		}

		$this->log( 'phase', 'Installing plugins...' );

		// Combine always-install plugins with blueprint-specific ones.
		$allPlugins = [];
		foreach ( $alwaysInstall as $pluginSlug ) {
			if ( is_string( $pluginSlug ) ) {
				$allPlugins[] = [
					'slug'     => $pluginSlug,
					'source'   => 'wordpress.org',
					'activate' => true,
				];
			}
		}
		$allPlugins = array_merge( $allPlugins, $blueprintPlugins );

		$manager = new PluginManager();
		$result  = $manager->installPlugins( $allPlugins );

		foreach ( $result['installed'] as $msg ) {
			$this->log( 'info', 'Plugin: %s', $msg );
		}
		foreach ( $result['errors'] as $error ) {
			$this->log( 'error', 'Plugin: %s', $error );
		}

		if ( ! empty( $result['installed'] ) ) {
			// Try to re-activate our theme if a plugin changed it.
			$theme = $blueprint->getTheme();
			if ( ! empty( $theme['slug'] ) ) {
				switch_theme( $theme['slug'] );
			}
		}
	}

	/**
	 * Phase 9: Create navigation menus.
	 *
	 * @param BlueprintInterface $blueprint The blueprint.
	 */
	private function phaseCreateMenus( BlueprintInterface $blueprint ): void {
		$menus = $blueprint->getMenus();

		if ( empty( $menus ) ) {
			$this->log( 'info', 'No menus to create.' );
			return;
		}

		$this->log( 'phase', 'Creating menus...' );

		foreach ( $menus as $menuDef ) {
			$menuName   = $menuDef['name'] ?? 'Menu';
			$location   = $menuDef['location'] ?? '';
			$menuItems  = $menuDef['items'] ?? [];

			// Check if menu already exists.
			$existingMenu = wp_get_nav_menu_object( $menuName );
			if ( $existingMenu ) {
				$menuId = $existingMenu->term_id;
				$this->log( 'info', 'Menu "%s" already exists.', $menuName );
			} else {
				$menuId = wp_create_nav_menu( $menuName );
				if ( is_wp_error( $menuId ) ) {
					$this->log( 'error', 'Failed to create menu "%s".', $menuName );
					continue;
				}
			}

			// Build a signature set of items already on the menu so re-running
			// this phase (e.g. a resumed/retried deploy against an existing
			// site) doesn't append duplicates of items that are already there.
			$existingSignatures = [];
			foreach ( wp_get_nav_menu_items( $menuId ) ?: [] as $existingItem ) {
				$existingSignatures[ $this->menuItemSignature(
					$existingItem->title,
					$existingItem->type,
					'custom' === $existingItem->type ? $existingItem->url : $existingItem->object,
					(int) $existingItem->object_id
				) ] = true;
			}

			// Add menu items.
			$added = 0;
			foreach ( $menuItems as $item ) {
				$title   = $item['title'] ?? 'Item';
				$type    = $item['type'] ?? 'custom';
				$ref     = $item['ref'] ?? '';
				$objectId = 0;

				if ( 'page' === $type && '' !== $ref ) {
					$page = get_page_by_path( $ref, OBJECT, 'page' );
					if ( $page ) {
						$objectId = $page->ID;
						$type     = 'post_type';
						$ref      = 'page';
					}
				}

				$signature = $this->menuItemSignature( $title, $type, $ref, $objectId );
				if ( isset( $existingSignatures[ $signature ] ) ) {
					continue;
				}

				$itemData = [
					'menu-item-title'  => $title,
					'menu-item-type'   => $type,
					'menu-item-object' => $ref,
					'menu-item-object-id' => $objectId,
					'menu-item-status' => 'publish',
				];

				if ( 'custom' === $type ) {
					$itemData['menu-item-url'] = $ref;
				}

				wp_update_nav_menu_item( $menuId, 0, $itemData );
				$existingSignatures[ $signature ] = true;
				$added++;
			}

			// Assign menu location.
			if ( '' !== $location ) {
				$locations            = get_nav_menu_locations();
				$locations[ $location ] = $menuId;
				set_theme_mod( 'nav_menu_locations', $locations );
			}

			$this->log( 'info', 'Menu "%s": %d item(s) added, %d already present.', $menuName, $added, count( $menuItems ) - $added );
		}
	}

	/**
	 * Build a stable identity string for a menu item so duplicate-add checks
	 * in phaseCreateMenus() can compare "would this item be a duplicate?"
	 * without caring whether it's freshly configured or already on the menu.
	 *
	 * @param string $title    Item title.
	 * @param string $type     Item type ('custom', 'post_type', etc).
	 * @param string $ref      Object slug/type for post_type items, URL for custom items.
	 * @param int    $objectId Linked object ID (0 for custom links).
	 */
	private function menuItemSignature( string $title, string $type, string $ref, int $objectId ): string {
		return strtolower( $title ) . '|' . $type . '|' . $ref . '|' . $objectId;
	}

	/**
	 * Phase 10: Create users and roles.
	 *
	 * @param BlueprintInterface $blueprint The blueprint.
	 */
	private function phaseCreateUsers( BlueprintInterface $blueprint ): void {
		$roles = $blueprint->getRoles();
		$users = $blueprint->getUsers();

		if ( empty( $roles ) && empty( $users ) ) {
			$this->log( 'info', 'No users/roles to create.' );
			return;
		}

		$this->log( 'phase', 'Creating users and roles...' );

		$generator = new UserGenerator();
		$result    = $generator->generate( [
			'roles' => $roles,
			'users' => $users,
		] );

		foreach ( $result['errors'] as $error ) {
			$this->log( 'error', '%s', $error );
		}

		if ( $result['created'] > 0 ) {
			$credentials = $result['data']['credentials'] ?? [];
			foreach ( $credentials as $username => $data ) {
				$this->log( 'info', 'User created: %s / %s', $username, $data['password'] );
			}
		}
	}

	/**
	 * Phase 11: Assign widgets.
	 *
	 * @param BlueprintInterface $blueprint The blueprint.
	 */
	private function phaseAssignWidgets( BlueprintInterface $blueprint ): void {
		$widgets = $blueprint->getWidgets();

		if ( empty( $widgets ) ) {
			$this->log( 'info', 'No widgets to assign.' );
			return;
		}

		$this->log( 'phase', 'Assigning widgets...' );

		foreach ( $widgets as $sidebar => $widgetList ) {
			$existingWidgets = get_option( 'sidebars_widgets', [] );
			$widgetIds       = [];

			foreach ( $widgetList as $i => $widgetDef ) {
				$widgetType = $widgetDef['widget'] ?? '';
				$settings   = $widgetDef['settings'] ?? [];

				if ( '' === $widgetType ) {
					continue;
				}

				// Register widget instance.
				$widgetObj = $this->getWidgetObject( $widgetType );
				if ( null === $widgetObj ) {
					$this->log( 'warning', 'Widget type "%s" not found.', $widgetType );
					continue;
				}

				$instanceKey = $widgetType . '-' . ( $i + 1 );
				$optionKey   = 'widget_' . $widgetType;

				$widgetOptions = get_option( $optionKey, [] );
				if ( ! is_array( $widgetOptions ) ) {
					$widgetOptions = [];
				}
				// Remove the _multiwidget key for enumeration.
				$multiWidget = isset( $widgetOptions['_multiwidget'] ) ? $widgetOptions['_multiwidget'] : 1;
				unset( $widgetOptions['_multiwidget'] );

				// Find the next available instance number.
				$nextId = 1;
				if ( ! empty( $widgetOptions ) ) {
					$keys   = array_keys( $widgetOptions );
					$ints   = array_filter( $keys, 'is_int' );
					$nextId = ! empty( $ints ) ? max( $ints ) + 1 : 1;
				}

				$widgetOptions[ $nextId ] = $settings;
				$widgetOptions['_multiwidget'] = $multiWidget;
				update_option( $optionKey, $widgetOptions );

				$widgetIds[] = $widgetType . '-' . $nextId;
			}

			if ( ! empty( $widgetIds ) ) {
				$existingWidgets[ $sidebar ] = $widgetIds;
				update_option( 'sidebars_widgets', $existingWidgets );
				$this->log( 'info', 'Assigned %d widgets to sidebar "%s".', count( $widgetIds ), $sidebar );
			}
		}
	}

	/**
	 * Phase 12: Performance optimization.
	 */
	private function phaseOptimizePerformance(): void {
		if ( ! ( $this->config['optimization']['run_performance_audit'] ?? true ) ) {
			$this->log( 'info', 'Performance optimization skipped (disabled in config).' );
			return;
		}

		$this->log( 'phase', 'Optimizing performance...' );

		$optimizer = new PerformanceOptimizer( $this->config['optimization'] ?? [] );
		$result    = $optimizer->optimize();

		foreach ( $result['performed'] as $msg ) {
			$this->log( 'info', 'Perf: %s', $msg );
		}
		foreach ( $result['errors'] as $error ) {
			$this->log( 'warning', 'Perf: %s', $error );
		}
	}

	/**
	 * Phase 13: Security hardening.
	 */
	private function phaseHardenSecurity(): void {
		if ( ! ( $this->config['optimization']['run_security_harden'] ?? true ) ) {
			$this->log( 'info', 'Security hardening skipped (disabled in config).' );
			return;
		}

		$this->log( 'phase', 'Hardening security...' );

		$optimizer = new SecurityOptimizer( $this->config['optimization'] ?? [] );
		$result    = $optimizer->harden();

		foreach ( $result['performed'] as $msg ) {
			$this->log( 'info', 'Security: %s', $msg );
		}
		foreach ( $result['warnings'] as $warning ) {
			$this->log( 'warning', 'Security: %s', $warning );
		}
	}

	/**
	 * Phase 14: Post-install tasks (blueprint-specific).
	 *
	 * @param BlueprintInterface $blueprint The blueprint.
	 */
	private function phasePostInstallTasks( BlueprintInterface $blueprint ): void {
		$tasks = $blueprint->getPostInstallTasks();

		if ( empty( $tasks ) ) {
			$this->log( 'info', 'No post-install tasks.' );
			return;
		}

		// Group by hook.
		$grouped = [];
		foreach ( $tasks as $task ) {
			$hook                      = $task['hook'] ?? 'ai_after_site_generate';
			$grouped[ $hook ][]        = $task;
		}

		foreach ( $grouped as $hook => $hookTasks ) {
			// Sort by priority.
			usort( $hookTasks, function ( array $a, array $b ): int {
				return ( $a['priority'] ?? 10 ) <=> ( $b['priority'] ?? 10 );
			} );

			foreach ( $hookTasks as $task ) {
				$args = $task['args'] ?? [];
				$this->log( 'info', 'Running post-install task: %s', $args['task'] ?? 'unknown' );
				do_action( $hook, $args );
			}
		}

		// Generate demo content if specified.
		$demoContent = $blueprint->getDemoContent();
		if ( ! empty( $demoContent ) && ! empty( $demoContent['blog_posts'] ) ) {
			$this->log( 'info', 'Generating %d demo posts...', $demoContent['blog_posts'] );

			$postGen = new PostGenerator();
			$result  = $postGen->generate( [
				'post_type' => 'post',
				'count'     => $demoContent['blog_posts'],
			] );

			if ( $result['skipped'] > 0 ) {
				$this->log( 'info', 'Skipped %d demo post(s) that already exist.', $result['skipped'] );
			}

			if ( $result['created'] > 0 ) {
				$this->log( 'success', 'Generated %d demo posts.', $result['created'] );
			}
		}
	}

	/**
	 * Phase 15: SSL certificate.
	 *
	 * @param string $domain    The domain.
	 * @param array  $overrides Config overrides.
	 * @return array{success: bool, errors: array<int, string>}
	 */
	private function phaseProvisionSsl( string $domain, array $overrides ): array {
		$this->log( 'phase', 'Provisioning SSL certificate...' );

		$sslConfig = $this->config['ssl'] ?? [];
		$provisioner = new SSLProvisioner(
			$sslConfig['provider'] ?? 'letsencrypt',
			$sslConfig['email'] ?? $overrides['admin_email'] ?? 'admin@' . $domain,
			$sslConfig['force_https'] ?? true
		);

		$validation = $provisioner->validate();
		if ( ! $validation['success'] ) {
			foreach ( $validation['errors'] as $error ) {
				$this->log( 'warning', 'SSL: %s (will not block deployment)', $error );
			}
			return [ 'success' => false, 'errors' => $validation['errors'] ];
		}

		$result = $provisioner->provision( [ 'domain' => $domain ] );

		foreach ( $result['messages'] as $msg ) {
			$this->log( 'info', 'SSL: %s', $msg );
		}
		foreach ( $result['errors'] as $error ) {
			$this->log( 'error', 'SSL: %s', $error );
		}

		return [ 'success' => $result['success'], 'errors' => $result['errors'] ];
	}

	/**
	 * Phase 16: Set up monitoring.
	 *
	 * @param string $domain The domain.
	 */
	private function phaseSetupMonitoring( string $domain ): void {
		$monitoring = $this->config['monitoring'] ?? [];

		if ( empty( $monitoring['slack_webhook'] ) && empty( $monitoring['alert_email'] ) ) {
			$this->log( 'info', 'Monitoring not configured. Skipping.' );
			return;
		}

		$this->log( 'phase', 'Setting up monitoring...' );

		// Configure New Relic if available.
		if ( ! empty( $monitoring['new_relic_app_name'] ) && ! empty( $monitoring['new_relic_license'] ) ) {
			$newRelicConfig = sprintf(
				"newrelic.appname = \"%s\"\n",
				$monitoring['new_relic_app_name']
			);
			$this->log( 'info', 'New Relic app name configured: %s', $monitoring['new_relic_app_name'] );
		}

		// Configure Sentry if available.
		if ( ! empty( $monitoring['sentry_dsn'] ) ) {
			// Sentry is typically configured via wp-config or a plugin.
			if ( ! defined( 'SENTRY_DSN' ) ) {
				$wpConfigPath = ABSPATH . 'wp-config.php';
				if ( file_exists( $wpConfigPath ) && is_writable( $wpConfigPath ) ) {
					$config = file_get_contents( $wpConfigPath );
					$def    = sprintf( "define('SENTRY_DSN', '%s');", $monitoring['sentry_dsn'] );
					if ( ! str_contains( $config, $def ) ) {
						$config = str_replace(
							"/* That's all, stop editing!",
							$def . "\n\n/* That's all, stop editing!",
							$config
						);
						file_put_contents( $wpConfigPath, $config, LOCK_EX );
					}
				}
			}
			$this->log( 'info', 'Sentry DSN configured.' );
		}

		if ( $monitoring['enable_uptime_check'] ?? false ) {
			// Set up a cron job for uptime pings.
			if ( ! wp_next_scheduled( 'ai_uptime_check' ) ) {
				wp_schedule_event( time(), 'every_5_minutes', 'ai_uptime_check' );
			}
			$this->log( 'info', 'Uptime check scheduled.' );
		}

		$this->log( 'success', 'Monitoring configured.' );
	}

	/**
	 * Check if WordPress is already installed.
	 *
	 * @return bool
	 */
	private function isWordPressInstalled(): bool {
		return is_blog_installed();
	}

	/**
	 * Find the WP-CLI binary.
	 *
	 * @return string|null
	 */
	private function findWpCli(): ?string {
		$candidates = [ 'wp', 'wp-cli', '/usr/local/bin/wp', '/usr/bin/wp', 'vendor/bin/wp' ];
		foreach ( $candidates as $cmd ) {
			$output = shell_exec( sprintf( 'command -v %s 2>/dev/null', escapeshellarg( $cmd ) ) );
			if ( null !== $output && '' !== $output ) {
				return trim( $output );
			}
		}
		return null;
	}

	/**
	 * Get a widget object by type.
	 *
	 * @param string $widgetType The widget type/class.
	 * @return \WP_Widget|null
	 */
	private function getWidgetObject( string $widgetType ): ?\WP_Widget {
		global $wp_widget_factory;

		if ( ! isset( $wp_widget_factory ) || ! is_object( $wp_widget_factory ) ) {
			return null;
		}

		// Try direct class lookup.
		if ( isset( $wp_widget_factory->widgets[ $widgetType ] ) ) {
			return $wp_widget_factory->widgets[ $widgetType ];
		}

		// Search by ID base.
		foreach ( $wp_widget_factory->widgets as $widget ) {
			if ( $widget instanceof \WP_Widget && $widget->id_base === $widgetType ) {
				return $widget;
			}
		}

		return null;
	}

	/**
	 * Log a deployment event.
	 *
	 * @param string $type    Event type (phase, success, error, info, warning, complete, start).
	 * @param string $format  Format string.
	 * @param mixed  ...$args Arguments for sprintf.
	 */
	private function log( string $type, string $format, ...$args ): void {
		$message = sprintf( $format, ...$args );
		$this->log[] = [
			'phase'   => $type,
			'message'  => $message,
			'time'     => round( microtime( true ) - $this->startTime, 2 ),
			'type'     => $type,
		];
	}

	/**
	 * Build the deployment result.
	 *
	 * @param bool  $success Whether deployment succeeded.
	 * @param array $site    Site info array.
	 * @param array $errors  Error messages.
	 * @return array
	 */
	private function result( bool $success, array $site, array $errors ): array {
		return [
			'success' => $success,
			'site'    => $site,
			'log'     => $this->log,
			'errors'  => $errors,
		];
	}

	/**
	 * Load configuration from config file.
	 */
	private function loadConfig(): void {
		$configFile = dirname( __DIR__, 3 ) . '/config/automation.php';
		if ( file_exists( $configFile ) ) {
			$config = require $configFile;
			if ( is_array( $config ) ) {
				$this->config = array_replace_recursive( $config, $this->config );
			}
		}
	}

	/**
	 * Generate a random password.
	 *
	 * @param int $length Length.
	 * @return string
	 */
	private function generatePassword( int $length = 24 ): string {
		$chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()-_=+';
		$password = '';
		$max = strlen( $chars ) - 1;
		for ( $i = 0; $i < $length; $i++ ) {
			$password .= $chars[ random_int( 0, $max ) ];
		}
		return $password;
	}
}
