<?php
// src/Admin/views/network-admin-panel.php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

$cacheDir    = get_site_option('nginxchampuru-network-cache_dir', '/var/cache/nginx');
$cacheLevels = get_site_option('nginxchampuru-network-cache_levels', '1:2');
$expires     = (array) get_site_option('nginxchampuru-network-default_expires', []);
$message     = isset($_GET['message']);
$pageLabels  = [
    'is_home'     => 'Home',
    'is_archive'  => 'Archives',
    'is_singular' => 'Singular',
    'is_feed'     => 'Feed',
    'other'       => 'Other',
];
?>
<h1><?php esc_html_e('Nginx Cache — Network Settings', 'nginxchampuru'); ?></h1>
<?php if ($message): ?>
<div class="updated"><p><?php esc_html_e('Settings saved.', 'nginxchampuru'); ?></p></div>
<?php endif; ?>
<form method="post">
    <?php wp_nonce_field('nginxchampuru-network-optionsave', 'nonce'); ?>
    <table class="form-table">
        <tr>
            <th scope="row"><?php esc_html_e('Cache Directory', 'nginxchampuru'); ?></th>
            <td><input type="text" name="cache_dir" value="<?php echo esc_attr((string) $cacheDir); ?>" class="regular-text" /></td>
        </tr>
        <tr>
            <th scope="row"><?php esc_html_e('Cache Levels', 'nginxchampuru'); ?></th>
            <td><input type="text" name="cache_levels" value="<?php echo esc_attr((string) $cacheLevels); ?>" class="small-text" /></td>
        </tr>
        <tr>
            <th scope="row"><?php esc_html_e('Default Cache Expires (seconds)', 'nginxchampuru'); ?></th>
            <td>
                <?php foreach ($pageLabels as $key => $label): ?>
                <label>
                    <?php echo esc_html($label); ?>:
                    <input type="number" name="expires[<?php echo esc_attr($key); ?>]"
                           value="<?php echo esc_attr((string) ($expires[$key] ?? 86400)); ?>" min="0" />
                </label><br>
                <?php endforeach; ?>
            </td>
        </tr>
    </table>
    <p class="submit">
        <input type="submit" class="button-primary" value="<?php esc_attr_e('Save Changes', 'nginxchampuru'); ?>" />
    </p>
</form>
