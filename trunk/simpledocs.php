<?php
/**
 * Plugin Name:       Simple Documentation and Knowledge Base
 * Plugin URI:        https://github.com/tdmrhn/simpledocs
 * Description:       Complete document management system compatible with major themes and FSE themes.
 * Version:           0.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            dmrhn
 * Author URI:        https://dmrhn.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       simpledocs
 */

if (!defined('ABSPATH')) exit;

require_once plugin_dir_path(__FILE__) . 'includes/simpledocs-installer.php';

class SimpleDocs {
    private static $instance;
    private $post_type = 'documents';
    private $taxonomy  = 'doc-type';

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->init_hooks();
    }

    private function init_hooks() {
        register_activation_hook(__FILE__, ['SimpleDocsInstaller', 'activate']);
        register_deactivation_hook(__FILE__, ['SimpleDocsInstaller', 'deactivate']);

        add_action('init', ['SimpleDocsInstaller', 'register_post_type_and_taxonomy']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_styles']);
        add_action('template_redirect', [$this, 'handle_redirects']);
        add_action('init', [$this, 'register_shortcodes']);

        // Only run classic theme functions if NOT FSE theme
        if (!$this->is_block_theme()) {
            add_action('pre_get_posts', [$this, 'modify_archive_query']);
            add_action('template_redirect', [$this, 'setup_archive_content_replacement']);
            add_action('dynamic_sidebar_before', [$this, 'maybe_replace_sidebar_content']);
        }
    }

    private function is_block_theme() {
        return function_exists('wp_is_block_theme') && wp_is_block_theme();
    }

    public function register_shortcodes() {
        add_shortcode('simpledocs_archive', [$this, 'archive_shortcode']);
        add_shortcode('simpledocs_navigation', [$this, 'navigation_shortcode']);
    }

    public function archive_shortcode() {
        return $this->render_archive_display();
    }

    public function navigation_shortcode() {
        ob_start();
        
        $widget = new SimpleDocs_Navigation_Widget();
        $widget->widget([], []);
        
        return ob_get_clean();
    }
    
    public function maybe_replace_sidebar_content($sidebar_id) {
        if (!is_singular($this->post_type)) {
            return;
        }
        
        $target_sidebars = [
            'sidebar-1', 'sidebar', 'primary', 'sidebar-primary', 'main-sidebar', 
            'sidebar-main', 'primary-sidebar', 'astra-sidebar', 'neve-sidebar', 
            'oceanwp-sidebar', 'kadence-sidebar', 'zakra-sidebar', 'blocksy-sidebar', 
            'generatepress-sidebar', 'sidebar-right', 'right-sidebar', 'blog-sidebar', 
            'content-sidebar', 'widget-area-1', 'primary-widget-area', 
            'sidebar-widget-area', 'avada-sidebar', 'default_sidebar', 
            'sidebar-1-sidebar', 'sidebar_primary', 'main', 'shop-sidebar', 
            'woocommerce-sidebar', 'ta-right-sidebar', 'right', 'widget-area', 
            'default-sidebar', 'main-widget-area', 'sidebar-blog', 'sidebar-widgets'
        ];
        
        if (in_array($sidebar_id, $target_sidebars)) {
            ob_start();
            add_action('dynamic_sidebar_after', function($check_sidebar_id) use ($sidebar_id) {
                if ($check_sidebar_id === $sidebar_id) {
                    ob_end_clean();
                    $widget = new SimpleDocs_Navigation_Widget();
                    $widget->widget([
                        'before_widget' => '<div class="widget sd-widget">',
                        'after_widget' => '</div>',
                    ], []);
                }
            });
        }
    }

    public function enqueue_styles() {
        $version = get_file_data(__FILE__, ['Version' => 'Version'])['Version'] ?? '0.1';

        if (is_post_type_archive($this->post_type) || is_tax($this->taxonomy)) {
            wp_enqueue_style('simpledocs-archive', plugin_dir_url(__FILE__) . 'build/archive.css', [], $version);
        }

        if (is_singular($this->post_type)) {
            wp_enqueue_style('simpledocs-single', plugin_dir_url(__FILE__) . 'build/single.css', [], $version);
        }

        if (is_singular($this->post_type) || is_post_type_archive($this->post_type) || is_tax($this->taxonomy)) {
            wp_enqueue_style('simpledocs', plugin_dir_url(__FILE__) . 'build/style.css', [], $version);
        }
    }

    public function handle_redirects() {
        if (!is_tax($this->taxonomy) || is_admin()) return;

        $term = get_queried_object();
        if (!($term instanceof WP_Term)) return;

        $first_doc = wp_cache_get("first_doc_{$term->term_id}", 'simpledocs');
        if (false === $first_doc) {
			// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_tax_query
            $first_doc = get_posts([
                'post_type' => $this->post_type,
                'posts_per_page' => 1,
                'tax_query' => [[
                    'taxonomy' => $this->taxonomy,
                    'field'    => 'term_id',
                    'terms'    => $term->term_id,
                ]],
                'no_found_rows'  => true,
                'fields'         => 'ids',
                'orderby' => 'menu_order',
                'order'   => 'ASC',
            ]);
            wp_cache_set("first_doc_{$term->term_id}", $first_doc, 'simpledocs', 300);
        }

        if (!empty($first_doc)) {
            wp_redirect(get_permalink($first_doc[0]->ID));
            exit;
        }
    }

    public function modify_archive_query($query) {
        if (is_admin() || !$query->is_main_query() || !is_post_type_archive($this->post_type)) return;
        $query->set('posts_per_page', -1);
    }

    public function setup_archive_content_replacement() {
        if (!is_post_type_archive($this->post_type)) return;

        add_action('loop_start', function ($query) {
            if ($query->is_main_query()) ob_start();
        });

        add_action('loop_end', function ($query) {
            if ($query->is_main_query()) {
                ob_end_clean();
                echo wp_kses_post($this->render_archive_display());
            }
        });
    }

    private function render_archive_display() {
        $terms = get_terms([
            'taxonomy'   => $this->taxonomy,
            'hide_empty' => true,
        ]);

        if (is_wp_error($terms) || empty($terms)) {
            return '<p>' . esc_html__('No document categories found.', 'simpledocs') . '</p>';
        }

        ob_start();
        foreach ($terms as $term) {
            $cache_key = "term_docs_{$term->slug}";
            $docs = wp_cache_get($cache_key, 'simpledocs');
            
            if (false === $docs) {
				// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_tax_query
                $docs = get_posts([
                    'post_type'      => $this->post_type,
                    'posts_per_page' => 5,
                    'tax_query'      => [[
                        'taxonomy' => $this->taxonomy,
                        'field'    => 'slug',
                        'terms'    => $term->slug,
                    ]],
                    'no_found_rows'  => true,
                    'fields'         => 'ids',
                    'orderby' => 'menu_order',
                    'order'   => 'ASC',
                ]);
                wp_cache_set($cache_key, $docs, 'simpledocs', 300);
            }
            ?>
            <div class="docs-card">
                <h2><?php echo esc_html($term->name); ?></h2>

                <?php if ($docs) : ?>
                    <ul class="docs-menu">
                        <?php foreach ($docs as $doc) : ?>
                            <li>
                                <a href="<?php echo esc_url(get_permalink($doc)); ?>">
                                    <?php echo esc_html(get_the_title($doc)); ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <div class="docs-actions">
                    <span class="count">
                        <?php 
                        // translators: %d is the number of documents in the category
                        echo esc_html(sprintf(_n('%d document', '%d documents', $term->count, 'simpledocs'), $term->count));
                        ?>
                    </span>
                    <a href="<?php echo esc_url(get_term_link($term)); ?>">
                        <?php esc_html_e('View All', 'simpledocs'); ?>
                    </a>
                </div>
            </div>
            <?php
        }
        return ob_get_clean();
    }
}

class SimpleDocs_Navigation_Widget extends WP_Widget {
    private $post_type = 'documents';
    private $taxonomy  = 'doc-type';

    
    public function __construct() {
        parent::__construct(
            'simpledocs_navigation_widget',
            __('Documentation Navigation', 'simpledocs'),
            ['description' => __('Navigation widget for documentation pages', 'simpledocs')]
        );
    }

    public function widget($args, $instance) {
        global $post;
        
        if (!is_singular($this->post_type) && !isset($args['shortcode_context'])) {
            return;
        }

        $terms = get_terms([
            'taxonomy'   => $this->taxonomy,
            'hide_empty' => true,
        ]);

        if (is_wp_error($terms) || empty($terms)) {
            return;
        }

        $current_post_id = is_singular($this->post_type) ? $post->ID : 0;
        $post_type_title = get_post_type_object($this->post_type)->labels->name ?? __('Documents', 'simpledocs');

        echo wp_kses_post($args['before_widget']);
        
        if (!empty($args['before_widget'])) {
            echo '<h3 class="widget-title">' . esc_html($post_type_title) . '</h3>';
        }
        ?>
        
        <ul class="sd-menu">
            <?php foreach ($terms as $term) : ?>
                <li>
                    <a href="<?php echo esc_url(get_term_link($term)); ?>">
                        <?php echo esc_html($term->name); ?>
                        <span><?php echo esc_html($term->count); ?></span>
                    </a>

                    <?php if ($current_post_id && has_term($term->term_id, $this->taxonomy, $current_post_id)) :
                        $cache_key = "nav_docs_{$term->slug}";
                        $term_docs = wp_cache_get($cache_key, 'simpledocs');
                        
                        if (false === $term_docs) {
							// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_tax_query
                            $term_docs = get_posts([
                                'post_type'      => $this->post_type,
                                'posts_per_page' => -1,
                                'tax_query'      => [[
                                    'taxonomy' => $this->taxonomy,
                                    'field'    => 'slug',
                                    'terms'    => $term->slug,
                                ]],
                                'no_found_rows'  => true,
                                'fields'         => 'ids',
                                'orderby' => 'menu_order',
                                'order'   => 'ASC',
                            ]);
                            wp_cache_set($cache_key, $term_docs, 'simpledocs', 300);
                        }
                        ?>
                        <?php if ($term_docs) : ?>
                            <ul class="sd-submenu">
                                <?php foreach ($term_docs as $doc_id) : ?>
                                    <li<?php echo ($current_post_id === $doc_id) ? ' class="active"' : ''; ?>>
                                        <a href="<?php echo esc_url(get_permalink($doc_id)); ?>">
                                            <?php echo esc_html(get_the_title($doc_id)); ?>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        
        <?php
        echo wp_kses_post($args['after_widget']);
    }
}

SimpleDocs::get_instance();
