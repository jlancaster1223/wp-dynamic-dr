<?php

/**
 * Plugin Name: Dynamic QR Code Generator
 * Plugin URI: https://jameslancaster.co.uk
 * Description: Generates QR codes that are stored and can have their routing updatesd dynamically.
 * Author: James Lancaster
 * Version: 1.0.1
 * Author URI: https://jameslancaster.co.uk
 * Text Domain: dynamic-qr
 */

// Exit if accessed directly.
if (! defined('ABSPATH')) {
    exit;
}

// We're going to create a new table called wp_dynamic_qr_codes
register_activation_hook(__FILE__, 'edqr_create_table');
function edqr_create_table() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'dynamic_qr_codes';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        qr_code_url varchar(255) NOT NULL,
        target_url varchar(255) NOT NULL,
        created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
        visits bigint(20) DEFAULT 0 NOT NULL,
        PRIMARY KEY  (id)
    ) $charset_collate;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);

    // We're going to setup a directory to store the QR code images
    $upload_dir = wp_upload_dir();
    $qr_code_dir = $upload_dir['basedir'] . '/dynamic_qr_codes';
    if (! file_exists($qr_code_dir)) {
        wp_mkdir_p($qr_code_dir);
    }
}

// Add an admin page into the menu called "Dynamic QR"
add_action('admin_menu', 'edqr_add_admin_menu');
function edqr_add_admin_menu() {
    add_menu_page(
        'Dynamic QR Codes',
        'Dynamic QR',
        'manage_options',
        'dynamic-qr-codes',
        'edqr_admin_page',
        'dashicons-qrcode',
        6
    );
}
function edqr_admin_page() {
    ?>
    <div class="wrap">
        <h1>Dynamic QR Codes</h1>
        <form method="post" action="">
            <?php wp_nonce_field('edqr_add_qr_code', 'edqr_nonce'); ?>
            <table class="form-table">
                <tr valign="top">
                    <th scope="row">Target URL</th>
                    <td><input type="url" name="target_url" required style="width: 300px;" /></td>
                </tr>
            </table>
            <?php submit_button('Generate QR Code'); ?>
        </form>
        <h2>Existing QR Codes</h2>
        <table class="widefat fixed" cellspacing="0">
            <thead>
                <tr>
                    <th id="columnname" class="manage-column column-columnname" scope="col">QR Code</th>
                    <th id="columnname" class="manage-column column-columnname" scope="col">Target URL</th>
                    <th id="columnname" class="manage-column column-columnname" scope="col">Created At</th>
                    <th id="columnname" class="manage-column column-columnname" scope="col">Visits</th>
                    <th id="columnname" class="manage-column column-columnname" scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php
                global $wpdb;
                $table_name = $wpdb->prefix . 'dynamic_qr_codes';
                $qr_codes = $wpdb->get_results("SELECT * FROM $table_name ORDER BY created_at DESC");
                if ($qr_codes) {
                    ?>
                    <?php foreach ($qr_codes as $code): ?>
                        <tr>
                            <td><img src="/wp-content/uploads/dynamic_qr_codes/<?=$code->qr_code_url;?>.png" alt="QR Code" width="100" height="100" /></td>
                            <td><a href="<?php echo esc_url($code->target_url); ?>" target="_blank"><?php echo esc_html($code->target_url); ?></a></td>
                            <td><?php echo esc_html($code->created_at); ?></td>
                            <td><?php echo esc_html($code->visits); ?></td>
                            <td>
                                <a href="<?php echo esc_url(site_url('/edqr/' . $code->qr_code_url)); ?>" target="_blank" class="button">View QR Code</a>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=dynamic-qr-codes&action=edit&id=' . $code->id)); ?>" class="button">Edit</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php } else {
                    echo '<tr><td colspan="4">No QR codes found.</td></tr>';
                }
                ?>
            </tbody>
        </table>
    </div>
    <?php
}
// Handle form submission to generate a new QR code
add_action('admin_init', 'edqr_handle_form_submission');
function edqr_handle_form_submission() {
    if (isset($_POST['edqr_nonce']) && wp_verify_nonce($_POST['edqr_nonce'], 'edqr_add_qr_code')) {
        if (isset($_POST['target_url']) && filter_var($_POST['target_url'], FILTER_VALIDATE_URL)) {
            $target_url = esc_url_raw($_POST['target_url']);
            global $wpdb;
            $table_name = $wpdb->prefix . 'dynamic_qr_codes';

            // Generate a unique QR code URL
            $unique_id = wp_generate_password(10, false, false);
            $qr_code_url = $unique_id;
            $qr_code_url__full = site_url('/edqr/' . $unique_id);

            // Generate the QR code image
            $upload_dir = wp_upload_dir();
            $qr_code_dir = $upload_dir['basedir'] . '/dynamic_qr_codes';
            $qr_code_path = $qr_code_dir . '/' . $unique_id . '.png';

            // Use a simple QR code generation library or API
            // For this example, we'll use the Google Chart API
            $qr_code_image_url = 'https://api.qrserver.com/v1/create-qr-code/?size=1000x1000&data=' . urlencode($qr_code_url__full);
            $image_data = file_get_contents($qr_code_image_url);
            file_put_contents($qr_code_path, $image_data);

            // Insert into database
            $wpdb->insert(
                $table_name,
                array(
                    'qr_code_url' => $qr_code_url,
                    'target_url' => $target_url,
                )
            );

            // Redirect to avoid resubmission
            wp_redirect(admin_url('admin.php?page=dynamic-qr-codes'));
            exit;
        } else {
            add_action('admin_notices', function() {
                echo '<div class="notice notice-error is-dismissible"><p>Invalid URL provided.</p></div>';
            });
        }
    }
}
// Handle QR code redirection
add_action('init', 'edqr_handle_qr_redirection');
function edqr_handle_qr_redirection() {
    if (isset($_GET['edqr'])) {
        $unique_id = sanitize_text_field($_GET['edqr']);
        global $wpdb;
        $table_name = $wpdb->prefix . 'dynamic_qr_codes';
        $qr_code_url = site_url('/edqr/' . $unique_id);
        $code = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_name WHERE qr_code_url = %s", $qr_code_url));
        if ($code) {
            wp_redirect($code->target_url);
            exit;
        } else {
            wp_die('Invalid QR code.');
        }
    }
}

// We need to actually generate the QR code image and save it to the uploads directory
// This is handled in the form submission function above
// We also need to handle editing existing QR codes
add_action('admin_init', 'edqr_handle_edit_qr_code');
function edqr_handle_edit_qr_code() {
    if (isset($_GET['action']) && $_GET['action'] === 'edit' && isset($_GET['id'])) {
        $id = intval($_GET['id']);
        global $wpdb;
        $table_name = $wpdb->prefix . 'dynamic_qr_codes';
        $code = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_name WHERE id = %d", $id));
        if ($code) {
            if (isset($_POST['edqr_nonce']) && wp_verify_nonce($_POST['edqr_nonce'], 'edqr_edit_qr_code')) {
                if (isset($_POST['target_url']) && filter_var($_POST['target_url'], FILTER_VALIDATE_URL)) {
                    $target_url = esc_url_raw($_POST['target_url']);
                    $wpdb->update(
                        $table_name,
                        array('target_url' => $target_url),
                        array('id' => $id),
                        array('%s'),
                        array('%d')
                    );
                    wp_redirect(admin_url('admin.php?page=dynamic-qr-codes'));
                    exit;
                } else {
                    add_action('admin_notices', function() {
                        echo '<div class="notice notice-error is-dismissible"><p>Invalid URL provided.</p></div>';
                    });
                }
            }
            add_action('admin_notices', function() use ($code) {
                ?>
                <div class="wrap">
                    <h1>Edit QR Code</h1>
                    <form method="post" action="">
                        <?php wp_nonce_field('edqr_edit_qr_code', 'edqr_nonce'); ?>
                        <table class="form-table">
                            <tr valign="top">
                                <th scope="row">Target URL</th>
                                <td><input type="url" name="target_url" value="<?php echo esc_attr($code->target_url); ?>" required style="width: 300px;" /></td>
                            </tr>
                        </table>
                        <?php submit_button('Update QR Code'); ?>
                    </form>
                </div>
                <?php
            });
        } else {
            wp_die('QR code not found.');
        }
    }
}

// If a url is going to 404, we're going to check if it's a dynamic qr code
add_action('template_redirect', 'edqr_check_404_for_qr_code');
function edqr_check_404_for_qr_code() {
    if (is_404()) {
        $request_uri = trim($_SERVER['REQUEST_URI'], '/');
        $parts = explode('/', $request_uri);
        if (count($parts) > 1 && $parts[0] === 'edqr') {
            $unique_id = sanitize_text_field($parts[1]);
            global $wpdb;
            $table_name = $wpdb->prefix . 'dynamic_qr_codes';
            $qr_code_url = $unique_id;
            $code = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_name WHERE qr_code_url = %s", $qr_code_url));
            if ($code) {
                // Increment visit count
                $wpdb->update(
                    $table_name,
                    array('visits' => $code->visits + 1),
                    array('id' => $code->id),
                    array('%d'),
                    array('%d')
                );
                wp_redirect($code->target_url);
                exit;
            } else {
                wp_die('Invalid QR code.');
            }
        }
    }
}