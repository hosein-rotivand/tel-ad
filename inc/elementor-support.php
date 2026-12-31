<?php
/**
 * Full Elementor & Elementor Pro Theme Builder Compatibility
 *
 * @package TelAd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register all Elementor Pro Theme Builder locations (Header, Footer, Single, Archive).
 */
function telad_register_elementor_locations( $elementor_theme_manager ) {
    $elementor_theme_manager->register_all_core_location();
}
add_action( 'elementor/theme/register_locations', 'telad_register_elementor_locations' );

/**
 * Register custom Elementor widget category for TelAd.
 */
function telad_add_elementor_widget_categories( $elements_manager ) {
    $elements_manager->add_category(
        'telad-widgets',
        array(
            'title' => __( 'تل‌اد (TelAd)', 'telad' ),
            'icon'  => 'eicon-paper-plane',
        )
    );
}
add_action( 'elementor/elements/categories_registered', 'telad_add_elementor_widget_categories' );

/**
 * Register custom Elementor Widget so the TelAd User Dashboard can be dragged into any Elementor page.
 */
function telad_register_elementor_widgets( $widgets_manager ) {
    if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
        return;
    }

    class TelAd_Elementor_Dashboard_Widget extends \Elementor\Widget_Base {

        public function get_name() {
            return 'telad_user_dashboard';
        }

        public function get_title() {
            return __( 'پنل کاربری تل‌اد', 'telad' );
        }

        public function get_icon() {
            return 'eicon-dashboard';
        }

        public function get_categories() {
            return array( 'telad-widgets' );
        }

        protected function register_controls() {
            $this->start_controls_section(
                'section_content',
                array(
                    'label' => __( 'تنظیمات پنل تل‌اد', 'telad' ),
                )
            );

            $this->add_control(
                'default_tab',
                array(
                    'label'   => __( 'صفحه پیش‌فرض هنگام باز شدن', 'telad' ),
                    'type'    => \Elementor\Controls_Manager::SELECT,
                    'default' => 'dashboard',
                    'options' => array(
                        'dashboard' => __( 'داشبورد عملکرد', 'telad' ),
                        'create'    => __( 'ساخت تبلیغ جدید', 'telad' ),
                        'campaigns' => __( 'کمپین‌های من', 'telad' ),
                        'channels'  => __( 'بانک کانال‌ها', 'telad' ),
                        'wallet'    => __( 'کیف‌پول ریالی', 'telad' ),
                        'settings'  => __( 'تنظیمات', 'telad' ),
                    ),
                )
            );

            $this->end_controls_section();
        }

        protected function render() {
            $settings = $this->get_settings_for_display();
            $tab      = sanitize_key( $settings['default_tab'] ?? 'dashboard' );
            echo do_shortcode( '[telad_dashboard default_tab="' . esc_attr( $tab ) . '"]' );
        }
    }

    $widgets_manager->register( new TelAd_Elementor_Dashboard_Widget() );
}
add_action( 'elementor/widgets/register', 'telad_register_elementor_widgets' );
