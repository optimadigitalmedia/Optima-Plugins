<?php
/**
 * Plugin Name:       Optima Build
 * Plugin URI:        https://optimadigitalmedia.com
 * Description:       The Optima menu on every site: Overview (is the site all right, what needs you, what Optima is doing), one Inbox, Site health, and Build for the site's operators (updates, features, design).
 * Version:           0.7.12.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Author:            Optima Digital
 * Author URI:        https://optimadigitalmedia.com
 * License:           GPL-2.0-or-later
 * Text Domain:       optima-build
 * Update URI:        https://github.com/optimadigitalmedia/Optima-Plugins/optima-build
 *
 * @package Optima_Build
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Prefixed OPTIMA_HUB_ on purpose: the Optima Digital theme already defines a
// OPTIMA_BUILD_MENU constant for its own menu.
define( 'OPTIMA_HUB_VERSION', '0.7.12.0' );
define( 'OPTIMA_HUB_FILE', __FILE__ );
define( 'OPTIMA_HUB_DIR', plugin_dir_path( __FILE__ ) );
define( 'OPTIMA_HUB_URL', plugin_dir_url( __FILE__ ) );

// Self-updating from the Optima Plugins releases (see includes/class-optima-plugin-updater.php).
// Loaded on plugins_loaded, after every plugin's own file, so older Optima
// plugins that still declare the shared class at load time always go first.
add_action(
	'plugins_loaded',
	static function () {
		require_once __DIR__ . '/includes/class-optima-plugin-updater.php';
		Optima_Plugin_Updater::boot( __DIR__ . '/optima-build.php', 'optima-build' );
	},
	0
);

require_once OPTIMA_HUB_DIR . 'includes/class-optima-admin-ui.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-owns.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-design.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-menu.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-access.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-lock.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-catalog.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-features.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-requests.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-secret.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-health.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-security.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-plugins.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-wp-health.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-form-mail.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-form-test.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-robots.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-privacy.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-setup.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-admin.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-update-report.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-updates.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-business.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-pages.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-glance.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-overview.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-inbox.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-mail.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-dashboard.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-themes.php';
require_once OPTIMA_HUB_DIR . 'includes/class-optima-hub-watch.php';

Optima_Hub_Design::boot();
Optima_Hub_Menu::boot();
Optima_Hub_Lock::boot();
Optima_Hub_Features::boot();
Optima_Hub_Requests::boot();
Optima_Hub_Admin::boot();
Optima_Hub_Business::boot();
Optima_Hub_Pages::boot();
Optima_Hub_Overview::boot();
Optima_Hub_Inbox::boot();
Optima_Hub_Secret::boot();
Optima_Hub_Health::boot();
Optima_Hub_Security::boot();
Optima_Hub_WP_Health::boot();
Optima_Hub_Form_Mail::boot();
Optima_Hub_Form_Test::boot();
Optima_Hub_Robots::boot();
Optima_Hub_Privacy::boot();
Optima_Hub_Setup::boot();
Optima_Hub_Mail::boot();
Optima_Hub_Dashboard::boot();
Optima_Hub_Themes::boot();
Optima_Hub_Watch::boot();

register_deactivation_hook( __FILE__, array( 'Optima_Hub_Watch', 'unschedule' ) );
register_deactivation_hook( __FILE__, array( 'Optima_Hub_Form_Test', 'unschedule' ) );
