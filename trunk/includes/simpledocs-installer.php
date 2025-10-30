<?php
if (!defined('ABSPATH')) {
    exit;
}

class SimpleDocsInstaller {

    public static function activate() {
        self::register_post_type_and_taxonomy();
        flush_rewrite_rules();
        
        if (self::is_block_theme()) {
            self::remove_block_theme_templates();
            self::create_block_theme_templates();
        }
        
        add_action('after_switch_theme', array(__CLASS__, 'handle_theme_switch'));
    }

    public static function deactivate() {
        flush_rewrite_rules();
        self::remove_block_theme_templates();
        
        remove_action('after_switch_theme', array(__CLASS__, 'handle_theme_switch'));
    }

    public static function handle_theme_switch() {
        if (self::is_block_theme()) {
            self::remove_block_theme_templates();
            self::create_block_theme_templates();
        }
    }

    public static function init_hooks() {
        add_action('after_switch_theme', array(__CLASS__, 'handle_theme_switch'));
    }

    public static function is_block_theme() {
        return wp_is_block_theme();
    }

    public static function get_theme_templates_dir() {
        $theme_dir = get_stylesheet_directory();
        $templates_dir = $theme_dir . '/templates';
        
        if (!file_exists($templates_dir)) {
            wp_mkdir_p($templates_dir);
        }
        
        return $templates_dir;
    }

    public static function create_block_theme_templates() {
        $templates_dir = self::get_theme_templates_dir();
        
        if (!$templates_dir) {
            return false;
        }

        $plugin_templates_dir = self::get_plugin_templates_dir();
        $template_files = array(
            'archive-documents.html',
            'single-documents.html'
        );
        
        foreach ($template_files as $filename) {
            $source_file = $plugin_templates_dir . '/' . $filename;
            $destination_file = $templates_dir . '/' . $filename;
            
            if (!file_exists($destination_file) && file_exists($source_file)) {
                $result = copy($source_file, $destination_file);
                
                if ($result === false) {
                    self::log_debug_message("SimpleDocsInstaller: Failed to copy template file: " . $filename);
                } else {
                    self::log_debug_message("SimpleDocsInstaller: Successfully copied template file: " . $filename);
                }
            } elseif (!file_exists($source_file)) {
                self::log_debug_message("SimpleDocsInstaller: Source template file not found: " . $source_file);
            } else {
                self::log_debug_message("SimpleDocsInstaller: Template file already exists: " . $destination_file);
            }
        }
        
        return true;
    }

    public static function remove_block_theme_templates() {
        $templates_dir = self::get_theme_templates_dir();
        
        if (!$templates_dir) {
            return false;
        }

        $template_files = array(
            'archive-documents.html',
            'single-documents.html'
        );
        
        foreach ($template_files as $filename) {
            $file_path = $templates_dir . '/' . $filename;
            
            if (file_exists($file_path)) {
                $content = file_get_contents($file_path);
                if (strpos($content, '[simpledocs_') !== false) {
                    if (wp_delete_file($file_path)) {
                        self::log_debug_message("SimpleDocsInstaller: Removed template file: " . $file_path);
                    } else {
                        self::log_debug_message("SimpleDocsInstaller: Failed to remove template file: " . $file_path);
                    }
                }
            }
        }
        
        return true;
    }

    public static function get_plugin_templates_dir() {
        $plugin_dir = dirname(__FILE__);
        $templates_dir = $plugin_dir . '/templates';
        
        return $templates_dir;
    }

    public static function force_recreate_templates() {
        if (self::is_block_theme()) {
            self::remove_block_theme_templates();
            self::create_block_theme_templates();
        }
    }

    private static function log_debug_message($message) {
        //if (defined('WP_DEBUG') && WP_DEBUG) {
        //    trigger_error($message, E_USER_NOTICE);
        //}
    }

    public static function register_post_type_and_taxonomy() {
        $labels = array(
            'name'                  => _x('Documents', 'Post Type General Name', 'simpledocs'),
            'singular_name'         => _x('Document', 'Post Type Singular Name', 'simpledocs'),
            'menu_name'             => __('Documents', 'simpledocs'),
            'name_admin_bar'        => __('Document', 'simpledocs'),
            'archives'              => __('Document Archives', 'simpledocs'),
            'attributes'            => __('Document Attributes', 'simpledocs'),
            'parent_item_colon'     => __('Parent Document:', 'simpledocs'),
            'all_items'             => __('All Documents', 'simpledocs'),
            'add_new_item'          => __('Add New Document', 'simpledocs'),
            'add_new'               => __('Add New', 'simpledocs'),
            'new_item'              => __('New Document', 'simpledocs'),
            'edit_item'             => __('Edit Document', 'simpledocs'),
            'update_item'           => __('Update Document', 'simpledocs'),
            'view_item'             => __('View Document', 'simpledocs'),
            'view_items'            => __('View Documents', 'simpledocs'),
            'search_items'          => __('Search Document', 'simpledocs'),
            'not_found'             => __('Not found', 'simpledocs'),
            'not_found_in_trash'    => __('Not found in Trash', 'simpledocs'),
            'featured_image'        => __('Featured Image', 'simpledocs'),
            'set_featured_image'    => __('Set featured image', 'simpledocs'),
            'remove_featured_image' => __('Remove featured image', 'simpledocs'),
            'use_featured_image'    => __('Use as featured image', 'simpledocs'),
            'insert_into_item'      => __('Insert into document', 'simpledocs'),
            'uploaded_to_this_item' => __('Uploaded to this document', 'simpledocs'),
            'items_list'            => __('Documents list', 'simpledocs'),
            'items_list_navigation' => __('Documents list navigation', 'simpledocs'),
            'filter_items_list'     => __('Filter documents list', 'simpledocs'),
        );
        $args = array(
            'label'                 => __('Document', 'simpledocs'),
            'labels'                => $labels,
            'supports'              => array('title', 'editor', 'thumbnail', 'excerpt', 'custom-fields', 'page-attributes'),
            'taxonomies'            => array('doc-type'),
            'hierarchical'          => false,
            'public'                => true,
            'show_ui'               => true,
            'show_in_menu'          => true,
            'menu_position'         => 5,
            'menu_icon'             => 'dashicons-media-document',
            'show_in_admin_bar'     => true,
            'show_in_nav_menus'     => true,
            'can_export'            => true,
            'has_archive'           => 'documents',
            'exclude_from_search'   => false,
            'publicly_queryable'    => true,
            'capability_type'       => 'post',
            'show_in_rest'          => true,
        );
        register_post_type('documents', $args);

        $tax_labels = array(
            'name'                       => _x('Document Types', 'Taxonomy General Name', 'simpledocs'),
            'singular_name'              => _x('Document Type', 'Taxonomy Singular Name', 'simpledocs'),
            'menu_name'                  => __('Document Types', 'simpledocs'),
            'all_items'                  => __('All Document Types', 'simpledocs'),
            'parent_item'                => __('Parent Document Type', 'simpledocs'),
            'parent_item_colon'          => __('Parent Document Type:', 'simpledocs'),
            'new_item_name'              => __('New Document Type Name', 'simpledocs'),
            'add_new_item'               => __('Add New Document Type', 'simpledocs'),
            'edit_item'                  => __('Edit Document Type', 'simpledocs'),
            'update_item'                => __('Update Document Type', 'simpledocs'),
            'view_item'                  => __('View Document Type', 'simpledocs'),
            'separate_items_with_commas' => __('Separate types with commas', 'simpledocs'),
            'add_or_remove_items'        => __('Add or remove types', 'simpledocs'),
            'choose_from_most_used'      => __('Choose from the most used', 'simpledocs'),
            'popular_items'              => __('Popular Document Types', 'simpledocs'),
            'search_items'               => __('Search Document Types', 'simpledocs'),
            'not_found'                  => __('Not Found', 'simpledocs'),
            'no_terms'                   => __('No document types', 'simpledocs'),
            'items_list'                 => __('Document types list', 'simpledocs'),
            'items_list_navigation'      => __('Document types list navigation', 'simpledocs'),
        );
        $tax_args = array(
            'labels'                     => $tax_labels,
            'hierarchical'               => true,
            'public'                     => true,
            'show_ui'                    => true,
            'show_admin_column'          => true,
            'show_in_nav_menus'          => true,
            'show_tagcloud'              => true,
            'show_in_rest'               => true,
            'rewrite'                    => array('slug' => 'doc-type'),
        );
        register_taxonomy('doc-type', array('documents'), $tax_args);
    }
}