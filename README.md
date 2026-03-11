# Ultimate Member + Spectra Block Theme Redirect Bug

## Summary

A compatibility bug between **Ultimate Member** (v2.11.2) and **Spectra** (Ultimate Addons for Gutenberg, v2.19.20) causes all single post/page requests to **302 redirect to the homepage** for non-logged-in users when using a block theme.

The bug is triggered by the existence of a `page-user` block template in the database. This is a custom template WordPress creates when you customize the "User" page template in the Site Editor.

## Affected Versions

| Plugin | Version |
|--------|---------|
| Ultimate Member | 2.11.2 (latest as of March 2026) |
| Spectra (UAG) | 2.19.20 (latest as of March 2026) |
| WordPress | 6.x with block theme active |

## Symptoms

- All articles/posts return **302 redirect to homepage** for logged-out visitors
- Homepage loads normally (200)
- Admin/logged-in users are unaffected
- Response headers include `x-redirect-by: WordPress`
- The redirect happens instantly — no page content is rendered

## Root Cause

### The Chain of Events

1. **Spectra** calls `get_block_templates()` early during every page load (in `determine_template_post_type()`) to resolve which block templates to use for asset generation.

2. WordPress finds a `page-user` template (post type `wp_template`) in the database and calls `_build_block_template_result_from_post()` to process it.

3. Inside that function, `_wp_build_title_and_description_for_single_post_type_block_template()` extracts the slug `user` from the template name `page-user` and creates a **new `WP_Query`** to look up the page with that slug — which is the Ultimate Member profile page.

4. This `WP_Query` triggers Ultimate Member's `filter_protected_posts()` filter (hooked on `the_posts` at priority 99).

5. UM's `get_post_privacy_settings()` has **hardcoded special-case logic** for the "user" page: when a non-logged-in visitor queries this page, it overrides the restriction settings to force a redirect:

   ```php
   // class-access.php ~line 2050
   if ( ! is_user_logged_in() && um_is_core_post( $post, 'user' )
        && $restriction['_um_accessible'] == '2'
        && $restriction['_um_noaccess_action'] == '0' ) {
       $restriction = array(
           '_um_accessible'          => '2',
           '_um_noaccess_action'     => '1',        // Force redirect
           '_um_access_redirect'     => '1',        // Use custom URL
           '_um_access_redirect_url' => get_home_url() // Redirect to homepage
       );
   }
   ```

6. Back in `filter_protected_posts()`, the query is treated as singular (because it queries by `name`), so it enters the singular branch and hits:

   ```php
   // class-access.php ~line 1515
   exit( wp_redirect( $redirect ) );
   ```

7. The `exit()` call **terminates the entire PHP process** — the actual page request never gets a chance to render.

### Key Technical Details

- The `WP_Query` created by `_wp_build_title_and_description_for_single_post_type_block_template()` is **not the main query**, but UM's `filter_protected_posts()` runs on ALL queries via the `the_posts` filter.
- UM uses `exit(wp_redirect(...))` which cannot be intercepted — even hooking into `wp_redirect` and returning `false` won't prevent the `exit()`.
- The bug only triggers when a `page-user` template exists in the `wp_posts` table. This template is created when someone customizes the User page template in the WordPress Site Editor.

### Visual Flow

```
Request: GET /any-article/
    │
    ├─ Spectra: determine_template_post_type()
    │   └─ get_block_templates()
    │       └─ _build_block_template_result_from_post("page-user")
    │           └─ _wp_build_title_and_description_for_single_post_type_block_template()
    │               └─ new WP_Query(['name' => 'user', 'post_type' => 'page'])
    │                   └─ filter: the_posts (priority 99)
    │                       └─ UM: filter_protected_posts()
    │                           └─ get_post_privacy_settings(693) ← UM "User" page
    │                               └─ Special case: override to redirect
    │                                   └─ exit(wp_redirect(homepage))  ← KILLS REQUEST
    │
    ✗ Article never renders
```

## Fix

### Option 1: Patch UM's `filter_protected_posts()` (Recommended)

This is the proper fix — it addresses the root cause in the code so templates can exist safely.

In `wp-content/plugins/ultimate-member/includes/core/class-access.php`, find the `filter_protected_posts()` method. Inside the `foreach` loop, wrap the `exit(wp_redirect())` block in a main query check:

```php
// BEFORE (original):
} elseif ( '1' == $restriction['_um_noaccess_action'] ) {
    $curr = UM()->permalinks()->get_current_url();
    // ... redirect logic ...
    exit( wp_redirect( $redirect ) );
}

// AFTER (patched):
} elseif ( '1' == $restriction['_um_noaccess_action'] ) {
    if ( ! is_object( $query ) || ! is_a( $query, 'WP_Query' ) || $query->is_main_query() ) {
        $curr = UM()->permalinks()->get_current_url();
        // ... redirect logic ...
        exit( wp_redirect( $redirect ) );
    }
}
```

See [`fix-code.php`](fix-code.php) for the full before/after with detailed comments.

> **Note:** This modifies the UM plugin directly. It will be overwritten on plugin update — re-apply after updating UM until an official fix is released.

### Option 2: Remove the `page-user` templates (Workaround)

If you can't patch the plugin, remove the template that triggers the bug:

```sql
UPDATE wp_posts
SET post_status = 'trash'
WHERE post_name = 'page-user'
AND post_type = 'wp_template';
```

Replace `wp_posts` with your prefixed table name if applicable.

**Downsides:** Removing templates can break site styling for the User page, and the template may be recreated if someone edits templates in the Site Editor.

### Option 3: WP-CLI

```bash
wp post list --post_type=wp_template --name=page-user --format=ids | xargs -I{} wp post update {} --post_status=trash
```

### Option 4: Via WordPress Admin

1. Go to **Appearance → Editor → Templates**
2. Find any template named "Page: User" or "User"
3. Delete it

### What does NOT work

- Setting `disable_restriction_pre_queries` in UM options does **not** fix this — the redirect logic in `filter_protected_posts` is separate.
- Hooking into `wp_redirect` to cancel the redirect won't work because UM calls `exit()` regardless of the filter return value.

## Proper Fix (for plugin authors)

### For Ultimate Member

The `filter_protected_posts()` method should not call `exit(wp_redirect(...))` on non-main queries. A check like this would prevent the issue:

```php
// In filter_protected_posts(), before the redirect:
if ( is_object( $query ) && ! $query->is_main_query() ) {
    // Don't redirect on secondary queries (e.g., template resolution)
    continue;
}
```

Alternatively, the hardcoded user page override in `get_post_privacy_settings()` should not apply when called from a non-main query context.

### For Spectra

The `determine_template_post_type()` method calls `get_block_templates()` without suppressing filters. It could temporarily remove problematic filters during template resolution:

```php
// Before calling get_block_templates():
remove_filter( 'the_posts', array( UM()->access(), 'filter_protected_posts' ), 99 );
$template_types = get_block_templates();
add_filter( 'the_posts', array( UM()->access(), 'filter_protected_posts' ), 99, 2 );
```

## How to Diagnose

If you suspect this bug, add a temporary mu-plugin to trace the redirect:

```php
<?php
// wp-content/mu-plugins/debug-redirect.php
add_filter("wp_redirect", function($location, $status) {
    if (rtrim($location, "/") === rtrim(home_url(), "/")) {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 15);
        $log = "REDIRECT to $location (status $status)\n";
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
```

Then check `wp-content/debug.log` (with `WP_DEBUG` and `WP_DEBUG_LOG` enabled). Look for `filter_protected_posts` and `get_block_templates` in the stack trace.

## References

- [Ultimate Member source — class-access.php](https://github.com/ultimatemember/ultimatemember/blob/master/includes/core/class-access.php)
- [Spectra source — GitHub](https://github.com/brainstormforce/wp-spectra)
- [WordPress block-template-utils.php](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-includes/block-template-utils.php)
- [UM Content Restriction docs](https://docs.ultimatemember.com/article/1736-content-restriction)

## License

This documentation is provided under [MIT License](LICENSE).
