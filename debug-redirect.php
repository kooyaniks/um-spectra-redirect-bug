<?php
/**
 * Plugin Name: Debug UM Redirect
 * Description: Diagnostic mu-plugin to trace Ultimate Member redirects. Drop into wp-content/mu-plugins/ and enable WP_DEBUG + WP_DEBUG_LOG.
 * Version: 1.0
 * License: MIT
 *
 * Usage:
 *   1. Copy this file to wp-content/mu-plugins/debug-redirect.php
 *   2. Add to wp-config.php:
 *        define('WP_DEBUG', true);
 *        define('WP_DEBUG_LOG', true);
 *        define('WP_DEBUG_DISPLAY', false);
 *   3. Visit any article as a logged-out user
 *   4. Check wp-content/debug.log for the redirect trace
 *   5. Remove this file when done debugging
 */

add_filter("wp_redirect", function($location, $status) {
    if (rtrim($location, "/") === rtrim(home_url(), "/")) {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 15);
        $log = "REDIRECT to $location (status $status)\n";
        $log .= "REQUEST_URI: " . $_SERVER["REQUEST_URI"] . "\n";
        foreach ($trace as $i => $frame) {
            $file = isset($frame["file"]) ? $frame["file"] : "?";
            $line = isset($frame["line"]) ? $frame["line"] : "?";
            $func = isset($frame["function"]) ? $frame["function"] : "?";
            $log .= "  #$i $file:$line $func()\n";
        }
        error_log($log);
    }
    return $location;
}, 1, 2);

add_filter("um_is_restricted_post", function($restricted, $post_id, $on_single_page) {
    if ($restricted) {
        $post = get_post($post_id);
        $restriction = get_post_meta($post_id, "um_content_restriction", true);
        error_log(
            "UM RESTRICTED: id=$post_id type={$post->post_type} name={$post->post_name} " .
            "meta=" . var_export($restriction, true)
        );
    }
    return $restricted;
}, 10, 3);
