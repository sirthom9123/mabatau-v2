<?php
/**
 * Plugin Name: Mabatau Core
 * Plugin URI: https://mabataugroup.co.za/
 * Description: Site functionality for mabataugroup.co.za: enquiries, Milestones, Projects, SEO, redirects and hardening.
 * Version: 0.1.4
 * Requires at least: 6.6
 * Requires PHP: 8.0
 * Author: Yehuda Solutions (Pty) Ltd
 * Author URI: https://yehudasolutions.com/
 * License: Proprietary
 * Text Domain: mabatau
 *
 * @package MabatauCore
 */

defined( 'ABSPATH' ) || exit;

define( 'MABATAU_CORE_VERSION', '0.1.4' );
define( 'MABATAU_CORE_FILE', __FILE__ );
define( 'MABATAU_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'MABATAU_CORE_URL', plugin_dir_url( __FILE__ ) );

require_once MABATAU_CORE_DIR . 'includes/settings.php';
require_once MABATAU_CORE_DIR . 'includes/mail.php';
require_once MABATAU_CORE_DIR . 'includes/hardening.php';
require_once MABATAU_CORE_DIR . 'includes/login.php';
require_once MABATAU_CORE_DIR . 'includes/milestones.php';
require_once MABATAU_CORE_DIR . 'includes/projects.php';
require_once MABATAU_CORE_DIR . 'includes/enquiries.php';
require_once MABATAU_CORE_DIR . 'includes/forms.php';
require_once MABATAU_CORE_DIR . 'includes/seo.php';
require_once MABATAU_CORE_DIR . 'includes/redirects.php';
require_once MABATAU_CORE_DIR . 'includes/setup.php';

/**
 * Activation: register content types, then flush rewrite rules once.
 */
function mabatau_core_activate() {
	mabatau_register_milestone_type();
	mabatau_register_project_type();
	mabatau_register_enquiry_type();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'mabatau_core_activate' );

/**
 * Deactivation: drop our rewrite rules. Data is kept.
 */
function mabatau_core_deactivate() {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'mabatau_core_deactivate' );
