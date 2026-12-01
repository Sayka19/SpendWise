<?php
/* Shared page skeleton. SpendWise has three page shells (public site, signed-in user area with a sidebar, admin panel).
 * Their visible frames differ, but the <head> boilerplate, the list of stylesheets and the list of scripts used to be
 * copied into each one. They now live here, so adding a stylesheet or renaming an asset is a one-line change.
 * Needs includes/auth_check.php (e(), asset_url(), BASE_URL) to be loaded first.
 */

// Script lists, relative to /assets. Pass one of these (or your own) to layout_scripts().
const LAYOUT_SCRIPTS_APP   = ['vendor/bootstrap/js/bootstrap.bundle.min.js', 'js/password-toggle.js', 'js/app.js'];
const LAYOUT_SCRIPTS_ADMIN = ['js/app.js'];

/* Prints everything from <!DOCTYPE> to </head>.
 *   $title        final text of <title>
 *   $stylesheets  paths relative to /assets, in the order they must load (later files override earlier ones)
 *   $description  optional <meta name="description"> */
function layout_head($title, array $stylesheets, $description = '') {
    echo "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n";
    echo "  <meta charset=\"UTF-8\">\n";
    echo "  <meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n";
    if ($description !== '') echo '  <meta name="description" content="' . e($description) . "\">\n";
    echo '  <title>' . e($title) . "</title>\n";
    echo '  <link rel="icon" href="' . e(asset_url('img/favicon.svg')) . "\" type=\"image/svg+xml\">\n";
    foreach ($stylesheets as $css) echo '  <link href="' . e(asset_url($css)) . "\" rel=\"stylesheet\">\n";
    echo "</head>\n";
}

/* Prints <script src> tags (files relative to /assets). Inline scripts stay in the page and need the CSP nonce. */
function layout_scripts(array $scripts) {
    foreach ($scripts as $js) echo '<script src="' . e(asset_url($js)) . "\"></script>\n";
}
