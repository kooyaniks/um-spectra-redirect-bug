<?php
/**
 * Fix: Ultimate Member + Spectra/FSE redirect bug
 *
 * Patches UM's filter_protected_posts() to only redirect on the main query.
 * Without this fix, secondary WP_Query calls (e.g. during block template
 * resolution) can match the UM "User" page and trigger exit(wp_redirect()),
 * killing the entire request before the actual page renders.
 *
 * How to apply:
 *   1. Open: wp-content/plugins/ultimate-member/includes/core/class-access.php
 *   2. Find the filter_protected_posts() method (~line 1395)
 *   3. Inside the foreach loop, find the block that handles redirects:
 *
 *        } elseif ( '1' == $restriction['_um_noaccess_action'] ) {
 *            $curr = UM()->permalinks()->get_current_url();
 *            ...
 *            exit( wp_redirect( $redirect ) );
 *
 *   4. Wrap the redirect block in a main query check:
 *
 *        } elseif ( '1' == $restriction['_um_noaccess_action'] ) {
 *            if ( ! is_object( $query ) || ! is_a( $query, 'WP_Query' ) || $query->is_main_query() ) {
 *                $curr = UM()->permalinks()->get_current_url();
 *                ...
 *                exit( wp_redirect( $redirect ) );
 *            }
 *
 *   This ensures exit(wp_redirect()) only fires on the main page query,
 *   not on internal queries triggered by get_block_templates() or similar.
 *
 * Why this works:
 *   The bug chain is:
 *     Spectra->get_block_templates()
 *       -> WP core _wp_build_title_and_description_for_single_post_type_block_template()
 *         -> new WP_Query(['name' => 'user'])   <-- secondary query, NOT main
 *           -> UM filter_protected_posts()
 *             -> exit(wp_redirect(homepage))     <-- kills entire request
 *
 *   By checking $query->is_main_query(), the redirect is skipped for the
 *   secondary template-resolution query while still working correctly for
 *   actual page visits to restricted content.
 *
 * Note: This patch modifies the UM plugin directly. It will be overwritten
 * if Ultimate Member is updated. Re-apply after updates until UM ships
 * an official fix.
 *
 * @see https://github.com/ultimatemember/ultimatemember/issues/XXXX
 */

// --- BEFORE (original UM code in filter_protected_posts) ---

/*
} elseif ( '1' == $restriction['_um_noaccess_action'] ) {
    $curr = UM()->permalinks()->get_current_url();

    if ( ! isset( $restriction['_um_access_redirect'] ) || '0' == $restriction['_um_access_redirect'] ) {

        exit( wp_redirect( esc_url_raw( add_query_arg( 'redirect_to', urlencode_deep( $curr ), um_get_core_page( 'login' ) ) ) ) );

    } elseif ( '1' == $restriction['_um_access_redirect'] ) {

        if ( ! empty( $restriction['_um_access_redirect_url'] ) ) {
            $redirect = $restriction['_um_access_redirect_url'];
        } else {
            $redirect = esc_url_raw( add_query_arg( 'redirect_to', urlencode_deep( $curr ), um_get_core_page( 'login' ) ) );
        }

        exit( wp_redirect( $redirect ) );
    }
}
*/

// --- AFTER (patched) ---

/*
} elseif ( '1' == $restriction['_um_noaccess_action'] ) {
    // Fix: Only redirect on main query. Secondary queries (e.g. Spectra/FSE
    // template resolution) can match UM core pages and trigger exit(wp_redirect()),
    // killing the entire request.
    if ( ! is_object( $query ) || ! is_a( $query, 'WP_Query' ) || $query->is_main_query() ) {
        $curr = UM()->permalinks()->get_current_url();

        if ( ! isset( $restriction['_um_access_redirect'] ) || '0' == $restriction['_um_access_redirect'] ) {

            exit( wp_redirect( esc_url_raw( add_query_arg( 'redirect_to', urlencode_deep( $curr ), um_get_core_page( 'login' ) ) ) ) );

        } elseif ( '1' == $restriction['_um_access_redirect'] ) {

            if ( ! empty( $restriction['_um_access_redirect_url'] ) ) {
                $redirect = $restriction['_um_access_redirect_url'];
            } else {
                $redirect = esc_url_raw( add_query_arg( 'redirect_to', urlencode_deep( $curr ), um_get_core_page( 'login' ) ) );
            }

            exit( wp_redirect( $redirect ) );
        }
    }
}
*/
