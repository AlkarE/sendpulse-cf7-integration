<?php

/**
 * Plugin Name: SendPulse + CF7 Integration (Modern SDK)
 * Description: Sync Contact Form 7 submissions to SendPulse using official REST API.
 * Version: 1.0
 * Author: Alkar Yekshambeyeu
 */

if (!defined('ABSPATH')) exit;

// Load Composer autoloader
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
  require_once __DIR__ . '/vendor/autoload.php';
} else {
  add_action('admin_notices', function () {
    echo '<div class="notice notice-error"><p><strong>SendPulse CF7:</strong> Run <code>composer install</code> in the plugin directory.</p></div>';
  });
  return;
}

use Sendpulse\RestApi\ApiClient;
use Sendpulse\RestApi\Storage\FileStorage;
use Sendpulse\RestApi\ApiClientException;

// === Settings Page ===
add_action('admin_menu', 'spcf7_menu');
add_action('admin_init', 'spcf7_settings');

function spcf7_menu()
{
  add_options_page('SendPulse CF7', 'SendPulse CF7', 'manage_options', 'spcf7', 'spcf7_page');
}

function spcf7_settings()
{
  register_setting('spcf7', 'spcf7_api_id');
  register_setting('spcf7', 'spcf7_secret');
  register_setting('spcf7', 'spcf7_book_id');
}

function spcf7_page()
{
?>
  <div class="wrap">
    <h1>SendPulse + CF7</h1>
    <form method="post" action="options.php">
      <?php settings_fields('spcf7'); ?>
      <table class="form-table">
        <tr>
          <th>API ID</th>
          <td><input type="text" name="spcf7_api_id" value="<?= esc_attr(get_option('spcf7_api_id')) ?>" class="regular-text"></td>
        </tr>
        <tr>
          <th>Secret Key</th>
          <td><input type="password" name="spcf7_secret" value="<?= esc_attr(get_option('spcf7_secret')) ?>" class="regular-text"></td>
        </tr>
        <tr>
          <th>Address Book ID</th>
          <td><input type="text" name="spcf7_book_id" value="<?= esc_attr(get_option('spcf7_book_id')) ?>" class="regular-text"></td>
        </tr>
      </table>
      <?php submit_button(); ?>
    </form>
  </div>
<?php
}

// === Send to SendPulse ===
function spcf7_send_to_sendpulse($email, $name = '')
{
  $api_id  = get_option('spcf7_api_id');
  $secret  = get_option('spcf7_secret');
  $book_id = get_option('spcf7_book_id');

  if (!$api_id || !$secret || !$book_id) {
    error_log('SendPulse CF7: Missing API credentials in settings.');
    return false;
  }

  // Create token storage dir (safe with WordPress)
  $token_dir = wp_upload_dir()['basedir'] . '/sendpulse-tokens';
  wp_mkdir_p($token_dir); // Ensures dir exists and is writable

  try {
    $storage = new FileStorage($token_dir);
    $api = new ApiClient($api_id, $secret, $storage);

    $payload = [
      'emails' => [
        [
          'email' => sanitize_email($email),
          'variables' => [
            'name' => sanitize_text_field($name ?: 'Subscriber')
          ]
        ]
      ]
    ];

    $result = $api->post("addressbooks/{$book_id}/emails", $payload);
    error_log('SendPulse CF7: Success – ' . print_r($result, true));
    return $result;
  } catch (ApiClientException $e) {
    error_log('SendPulse CF7 API Error: ' . $e->getMessage());
    error_log('HTTP Code: ' . $e->getCode());
    error_log('Response: ' . print_r($e->getResponse(), true));
  } catch (Exception $e) {
    error_log('SendPulse CF7 General Error: ' . $e->getMessage());
  }

  return false;
}

// === Hook into CF7 ===
add_action('wpcf7_mail_sent', 'spcf7_handle');
function spcf7_handle($form)
{
  if (!class_exists('WPCF7_Submission')) {
    error_log('SendPulse CF7: WPCF7_Submission class not found.');
    return;
  }

  $submission = WPCF7_Submission::get_instance();
  if (!$submission) return;

  $data = $submission->get_posted_data();
  $email = $data['your-email'] ?? $data['email'] ?? null;
  $name  = $data['your-name']  ?? $data['name']  ?? null;
  if (!$email || !$name) {
    error_log('SendPulse CF7: user name or email missing.');
    return false;
  }

  if ($email && is_email($email)) {
    spcf7_send_to_sendpulse($email, $name);
  }
}
