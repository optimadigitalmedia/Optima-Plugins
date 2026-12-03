<?php
/**
 * Plugin Name:       Optima Social Center
 * Description:       One private page per partner firm for its social posts: see every post, say yes, ask for a change or say not to post it, ask for a new post with pictures, check on a request, and read how last month's posts did. Each person gets their own private link, so every approval carries a name. Posts come in and answers go out through a scheduled routine; the site never holds a key to the scheduling tool.
 * Version:           0.1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Author:            Optima Digital
 * License:           GPL-2.0-or-later
 * Text Domain:       optima-social
 * Update URI:        https://github.com/optimadigitalmedia/Optima-Plugins/optima-social
 *
 * @package Optima_Social
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OPTIMA_SOCIAL_VERSION', '0.1.0.0' );
define( 'OPTIMA_SOCIAL_FILE', __FILE__ );
define( 'OPTIMA_SOCIAL_URL', plugin_dir_url( __FILE__ ) );

// Self-updating from the Optima Plugins releases (see includes/class-optima-plugin-updater.php).
// Loaded on plugins_loaded, after every plugin's own file, so older Optima
// plugins that still declare the shared class at load time always go first.
add_action(
	'plugins_loaded',
	static function () {
		require_once __DIR__ . '/includes/class-optima-plugin-updater.php';
		Optima_Plugin_Updater::boot( __DIR__ . '/optima-social.php', 'optima-social' );
	},
	0
);

require_once __DIR__ . '/includes/class-optima-admin-ui.php';
require_once __DIR__ . '/includes/class-optima-social-flow.php';
require_once __DIR__ . '/includes/class-optima-social-access.php';
require_once __DIR__ . '/includes/class-optima-social.php';
require_once __DIR__ . '/includes/class-optima-social-files.php';
require_once __DIR__ . '/includes/class-optima-social-store.php';
require_once __DIR__ . '/includes/class-optima-social-view.php';
require_once __DIR__ . '/includes/class-optima-social-mail.php';
require_once __DIR__ . '/includes/class-optima-social-page.php';
require_once __DIR__ . '/includes/class-optima-social-api.php';
require_once __DIR__ . '/includes/class-optima-social-sync.php';
require_once __DIR__ . '/includes/class-optima-social-inbox.php';
require_once __DIR__ . '/includes/class-optima-social-sample.php';
require_once __DIR__ . '/includes/class-optima-social-admin.php';

Optima_Social::boot();
Optima_Social_Store::boot();
Optima_Social_Page::boot();
Optima_Social_Api::boot();
Optima_Social_Sync::boot();
Optima_Social_Mail::boot();
Optima_Social_Admin::boot();

register_activation_hook( __FILE__, array( 'Optima_Social', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Optima_Social', 'deactivate' ) );
