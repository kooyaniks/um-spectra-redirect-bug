-- Fix: Trash the page-user block templates that trigger the UM redirect bug
-- Replace wp_posts with your table prefix if different (e.g., vt_posts)

-- Preview what will be changed
SELECT ID, post_name, post_type, post_status
FROM wp_posts
WHERE post_name = 'page-user'
AND post_type = 'wp_template';

-- Apply the fix
UPDATE wp_posts
SET post_status = 'trash'
WHERE post_name = 'page-user'
AND post_type = 'wp_template';
