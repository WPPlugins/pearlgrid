<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('pearlgrid_settings');
delete_option('pearlgrid_library');
