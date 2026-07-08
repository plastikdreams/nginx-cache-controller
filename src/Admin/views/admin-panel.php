<?php
// src/Admin/views/admin-panel.php
// Variables available: $plugin (Plugin instance), $defaultCacheParams, $methods
// (injected by AdminPage::admin_panel())
use NginxCacheController\Core\Plugin;

if (!defined('ABSPATH')) {
    exit;
}
if (!isset($plugin)) {
    $plugin = Plugin::get_instance();
}
?>
<div id="nginxchampuru-settings">

<?php if (isset($_GET['message']) && $_GET['message'] === "true"): ?>
<div id="message" class="updated"><p><?php _e("Saved.", "nginxchampuru"); ?></p></div>
<?php endif; ?>

<div class="title">
<div id="icon-options-general" class="icon32"><br /></div>
<h2>Nginx Cache Controller <a href="<?php echo esc_url(admin_url(sprintf('/admin-ajax.php?action=flushcache&redirect_to=%s&nonce=%s', urlencode($_SERVER['REQUEST_URI'] ?? '/'), wp_create_nonce('flushcache')))); ?>" class="add-new-h2"><?php _e("Flush All Caches", "nginxchampuru"); ?></a></h2>
</div>

<div id="poststuff">
<div id="post-body" class="metabox-holder columns-2">
<div id="post-body-content">

<h3><?php _e("Cache Expire", "nginxchampuru"); ?></h3>

<form action="admin.php?page=nginx-champuru" method="post">
<input type="hidden" name="nonce" value="<?php echo wp_create_nonce("nginxchampuru-optionsave"); ?>" />

<?php

$expires = get_option("nginxchampuru-cache_expires");
if (!is_array($expires)) {
    $expires = array();
}

?>

<table class="form-table">
<?php foreach ($defaultCacheParams as $par => $title): ?>
<tr>
    <?php
        if (isset($expires[$par]) && strlen((string) $expires[$par])) {
            $expires[$par] = intval($expires[$par]);
        } else {
            $expires[$par] = 86400;
        }
    ?>
    <th><?php echo esc_html($title); ?></th>
    <td><input type="text" class="int" name="expires[<?php echo esc_attr($par); ?>]" value="<?php echo $expires[$par]; ?>" /> sec</td>
</tr>
<?php endforeach; ?>
</table>


<h3><?php _e("Settings for Flush Cache", "nginxchampuru"); ?></h3>

<table class="form-table">
<tr>
    <th><?php _e("Enable Flush Cache", "nginxchampuru"); ?></th>
    <td>
        <?php $enableFlush = $plugin->is_enable_flush(); ?>
        <label><input type="radio" id="radio-yes" name="enable_flush" value="1" <?php checked($enableFlush, true); ?> /> <?php _e("Yes", "nginxchampuru"); ?></label>
        <label><input type="radio" id="radio-no" name="enable_flush" value="0" <?php checked($enableFlush, false); ?> /> <?php _e("No", "nginxchampuru"); ?></label>
    </td>
</tr>
</table>

<div id="enable-flush">

<h4><?php _e("Nginx Reverse Proxy Settings", "nginxchampuru"); ?></h4>

<table class="form-table">
<tr>
    <th><?php _e("Cache Directory", "nginxchampuru"); ?></th>
    <td><?php
        printf(
            '<input type="text" name="cache_dir" value="%s" %s/>',
            esc_attr($plugin->get_cache_dir()),
            (defined('NCC_CACHE_DIR') && file_exists(NCC_CACHE_DIR) ? 'readonly="readonly" ' : '')
        );
    ?></td>
</tr>
<tr>
    <th><?php _e("Cache Levels", "nginxchampuru"); ?></th>
    <td><?php
        printf(
            '<input type="text" name="cache_levels" value="%s" />',
            esc_attr($plugin->get_cache_levels())
        );
    ?></td>
</tr>
</table>

<h4><?php _e("Auto-Flush Hooks", "nginxchampuru"); ?></h4>

<table class="form-table">
<tr>
    <th><?php _e("On Publish", "nginxchampuru"); ?></th>
    <td>
        <?php
        $publishMethod = $plugin->get_flush_method('publish');
        echo '<select name="publish">';
        foreach ($methods as $value => $label) {
            printf('<option value="%s"%s>%s</option>', esc_attr($value), selected($publishMethod, $value, false), esc_html($label));
        }
        echo '</select>';
        ?>
    </td>
</tr>
<tr>
    <th><?php _e("On Comment Posted", "nginxchampuru"); ?></th>
    <td>
        <?php
        $commentMethod = $plugin->get_flush_method('comment');
        echo '<select name="comment">';
        foreach ($methods as $value => $label) {
            printf('<option value="%s"%s>%s</option>', esc_attr($value), selected($commentMethod, $value, false), esc_html($label));
        }
        echo '</select>';
        ?>
    </td>
</tr>
</table>


<h4><?php _e("Add Last modified", "nginxchampuru"); ?></h4>

<table class="form-table">
<tr>
    <th><?php _e("Add Last modified", "nginxchampuru"); ?></th>
    <td>
        <?php $addLastModified = $plugin->add_last_modified(); ?>
        <label><input type="radio" name="add_last_modified" value="1" <?php checked($addLastModified, true); ?> /> <?php _e("Yes", "nginxchampuru"); ?></label>
        <label><input type="radio" name="add_last_modified" value="0" <?php checked($addLastModified, false); ?> /> <?php _e("No", "nginxchampuru"); ?></label>
    </td>
</tr>
</table>

</div><!-- #enable-flush -->

<p class="submit"><input type="submit" name="submit" id="submit" class="button-primary" value="<?php _e("Save Changes", "nginxchampuru"); ?>"  /></p>
</form>


</div><!-- post-body-content -->

<div id="postbox-container-1" class="postbox-container">
    <div class="postbox">
        <div class="hndle"><h3>High Performance WordPress Cloud</h3></div>
        <div class="inside">
            <a href="https://amimoto-ami.com/"><img src="<?php echo NGINX_CACHE_CONTROLER_URL.'/img/amimoto.png'; ?>" alt="Amimoto"></a>
        </div>
    </div>
    <div class="postbox">
        <div class="title"><h3>Contributors</h3></div>
        <div class="inside">
            <ul>
                <li><a href="https://profiles.wordpress.org/miyauchi">Takayuki Miyauchi</a></li>
                <li><a href="https://profiles.wordpress.org/wokamoto">Wataru Okamoto</a></li>
                <li><a href="https://profiles.wordpress.org/gatespace">Kazue Igarashi</a></li>
            </ul>
        </div>
    </div>
    <div class="postbox">
        <div class="title"><h3>Translators</h3></div>
        <div class="inside">
                <li>(ja) <a href="https://tekapo.com/">Jotaki Taisuke</a></li>
                <li>(vi) <a href="https://bizover.net/">Trong</a></li>
        </div>
    </div>
</div>

</div><!-- post-body -->
</div><!-- $poststuff -->

</div><!-- #ninjax-expirescontrol -->

<script type="text/javascript">
(function($){
    $("#radio-yes").click(function(){
        $("#enable-flush").fadeIn(50);
    });
    $("#radio-no").click(function(){
        $("#enable-flush").fadeOut(50);
    });
    if ($("#radio-yes").prop('checked')) {
        $("#enable-flush").show();
    }
})(jQuery);
</script>
