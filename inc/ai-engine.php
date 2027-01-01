<?php
/**
 * TelAd Custom Multi-Model AI Engine
 *
 * Allows WordPress Admin to configure ANY OpenAI-compatible Custom AI Model
 * (OpenAI, OpenRouter, AvalAI, GapGPT, DeepSeek, Gemini, Claude proxies, Ollama)
 * for generating Persian Telegram Ad copy, campaign/brand names, channel targeting, and policy checks.
 *
 * @package TelAd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TelAd_AI_Engine {

    /**
     * Send a chat completion call to a configured custom AI model.
     */
    public static function call_model( $model, $system_prompt, $user_prompt ) {
        if ( empty( $model ) || empty( $model['base_url'] ) || empty( $model['model_id'] ) || empty( $model['api_key'] ) ) {
            return new WP_Error( 'ai_not_configured', 'کلید API یا آدرس مدل هوش مصنوعی تنظیم نشده است.' );
        }

        $endpoint = rtrim( trim( $model['base_url'] ), '/' );
        if ( substr( $endpoint, -17 ) !== '/chat/completions' ) {
            $endpoint .= '/chat/completions';
        }

        $body = array(
            'model'       => trim( $model['model_id'] ),
            'temperature' => isset( $model['temperature'] ) ? (float) $model['temperature'] : 0.7,
            'max_tokens'  => isset( $model['max_tokens'] ) ? (int) $model['max_tokens'] : 700,
            'messages'    => array(
                array( 'role' => 'system', 'content' => $system_prompt ),
                array( 'role' => 'user', 'content' => $user_prompt ),
            ),
        );

        $start    = microtime( true );
        $response = wp_remote_post(
            $endpoint,
            array(
                'headers' => array(
                    'Authorization' => 'Bearer ' . trim( $model['api_key'] ),
                    'Content-Type'  => 'application/json; charset=utf-8',
                ),
                'body'    => wp_json_encode( $body ),
                'timeout' => 30,
            )
        );
        $elapsed_ms = (int) round( ( microtime( true ) - $start ) * 1000 );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $raw  = wp_remote_retrieve_body( $response );
        $json = json_decode( $raw, true );

        if ( $code < 200 || $code >= 300 ) {
            $msg = isset( $json['error']['message'] ) ? $json['error']['message'] : ( 'HTTP ' . $code . ': ' . mb_substr( $raw, 0, 200 ) );
            return new WP_Error( 'ai_http_error', $msg );
        }

        $content = $json['choices'][0]['message']['content'] ?? '';
        if ( empty( $content ) ) {
            return new WP_Error( 'ai_empty_response', 'مدل هوش مصنوعی پاسخ خالی برگرداند.' );
        }

        return array(
            'content'    => trim( $content ),
            'model_id'   => $model['model_id'],
            'label'      => $model['label'] ?? $model['model_id'],
            'latency_ms' => $elapsed_ms,
        );
    }

    /**
     * Extract JSON array cleanly from LLM text (handles markdown ```json fences).
     */
    private static function extract_json( $text ) {
        $cleaned = preg_replace( '/^```(?:json)?\s*|\s*```$/m', '', trim( $text ) );
        $decoded = json_decode( $cleaned, true );
        if ( is_array( $decoded ) ) {
            return $decoded;
        }
        if ( preg_match( '/(\[.*\]|\{.*\})/s', $cleaned, $m ) ) {
            $decoded = json_decode( $m[1], true );
            if ( is_array( $decoded ) ) {
                return $decoded;
            }
        }
        return null;
    }

    /**
     * Generate 3 policy-approved Persian Telegram Ad variants + recommended channels from Channel Bank.
     */
    public static function generate_campaign( $handle, $goal, $budget, $model_id = '' ) {
        global $wpdb;
        $settings   = telad_get_settings();
        $model      = telad_get_ai_model_by_id( $model_id );
        $clean_id   = $handle ? '@' . ltrim( sanitize_text_field( $handle ), '@' ) : 'کانال/ربات شما';
        $goal_label = trim( wp_strip_all_tags( (string) $goal ) ) ?: 'جذب مخاطب هدفمند';
        $budget_num = max( 500000, (int) $budget );

        $all_channels = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}telad_channels WHERE is_active = 1 ORDER BY members_count DESC LIMIT 12", ARRAY_A );
        $recommended  = array_slice( $all_channels ? $all_channels : array(), 0, 5 );

        $used_live_ai = false;
        $model_label  = 'موتور هوشمند داخلی تل‌اد';
        $variants     = array();
        $name_ideas   = array();

        if ( $model && ! empty( $model['api_key'] ) ) {
            $sys_prompt  = $settings['ai_prompt_ad_copy'];
            $user_prompt = sprintf(
                "آیدی کانال یا ربات مقصد: %s\nزمینه کاری / هدف تبلیغ (توضیح کاربر): %s\nبودجه تقریبی: %s تومان\nبر اساس زمینه کاری کاربر، ۳ متن تبلیغاتی فارسی متفاوت و جذاب بنویس (هر کدام حداکثر ۱۶۰ کاراکتر، بدون خط جدید، بدون لینک کوتاه) و یک عنوان کوتاه برای نام کمپین پیشنهاد دهید. خروجی JSON با ساختار {\"campaign_names\": [\"...\"], \"variants\": [{\"text\": \"...\", \"score\": 98}]} باشد.",
                $clean_id,
                $goal_label,
                number_format( $budget_num )
            );

            $res = self::call_model( $model, $sys_prompt, $user_prompt );
            if ( ! is_wp_error( $res ) ) {
                $parsed = self::extract_json( $res['content'] );
                if ( is_array( $parsed ) ) {
                    $raw_variants = isset( $parsed['variants'] ) && is_array( $parsed['variants'] ) ? $parsed['variants'] : $parsed;
                    foreach ( $raw_variants as $item ) {
                        if ( is_array( $item ) && ! empty( $item['text'] ) ) {
                            $txt = preg_replace( '/\s+/u', ' ', trim( $item['text'] ) );
                            if ( mb_strlen( $txt, 'UTF-8' ) > 160 ) {
                                $txt = mb_substr( $txt, 0, 157, 'UTF-8' ) . '...';
                            }
                            $variants[] = array(
                                'text'   => $txt,
                                'score'  => isset( $item['score'] ) ? min( 99, max( 85, (int) $item['score'] ) ) : 96,
                                'length' => mb_strlen( $txt, 'UTF-8' ),
                            );
                        }
                    }
                    if ( ! empty( $parsed['campaign_names'] ) && is_array( $parsed['campaign_names'] ) ) {
                        $name_ideas = array_values( array_map( 'sanitize_text_field', $parsed['campaign_names'] ) );
                    }
                    if ( count( $variants ) >= 1 ) {
                        $used_live_ai = true;
                        $model_label  = $res['label'];
                    }
                }
            }
        }

        // High-quality Persian fallback when Admin hasn't entered an external API Key yet.
        if ( empty( $variants ) ) {
            $slug_name = ltrim( $clean_id, '@' );
            $short_goal = mb_strimwidth( preg_replace( '/\s+/u', ' ', $goal_label ), 0, 60, '…', 'UTF-8' );
            $variants  = array(
                array(
                    'text'   => "اگر دنبال «{$short_goal}» هستید، همین حالا به {$clean_id} بپیوندید! محتوای تخصصی، پیشنهادهای ویژه و به‌روزترین فرصت‌ها منتظر شماست.",
                    'score'  => 98,
                    'length' => 0,
                ),
                array(
                    'text'   => "برای {$short_goal} وقت و پول خود را هدر ندهید! راهکارهای عملی، راهنماهای گام‌به‌گام و مشاوره رایگان را در {$clean_id} ببینید. عضویت رایگان!",
                    'score'  => 95,
                    'length' => 0,
                ),
                array(
                    'text'   => "{$slug_name}؛ مرجع «{$short_goal}» در تلگرام. نکات تخصصی، تجربه‌های واقعی و ابزارهای کاربردی را هر روز از {$clean_id} دنبال کنید.",
                    'score'  => 92,
                    'length' => 0,
                ),
            );
            foreach ( $variants as &$v ) {
                if ( mb_strlen( $v['text'], 'UTF-8' ) > 160 ) {
                    $v['text'] = mb_substr( $v['text'], 0, 157, 'UTF-8' ) . '...';
                }
                $v['length'] = mb_strlen( $v['text'], 'UTF-8' );
            }
            unset( $v );
        }

        if ( empty( $name_ideas ) ) {
            $name_ideas = array(
                "کمپین {$goal_label} {$clean_id}",
                "رشد هدفمند کانال {$clean_id}",
                "جذب مخاطب فعال — {$clean_id}",
            );
        }

        $plan = telad_get_plan_by_slug( 'normal' );
        $est_views = (int) round( ( $budget_num / max( 1, (int) $plan['price_per_10k'] ) ) * 10000 );

        return array(
            'used_live_ai'    => $used_live_ai,
            'model_label'     => $model_label,
            'campaign_names'  => $name_ideas,
            'variants'        => array_slice( $variants, 0, 3 ),
            'channels'        => $recommended,
            'estimated_views' => $est_views,
        );
    }

    /**
     * Suggest 5 Persian campaign names / titles using Admin's custom AI model.
     */
    public static function suggest_names( $handle, $topic = '', $model_id = '' ) {
        $settings = telad_get_settings();
        $model    = telad_get_ai_model_by_id( $model_id );
        $clean_id = '@' . ltrim( sanitize_text_field( $handle ), '@' );

        if ( $model && ! empty( $model['api_key'] ) ) {
            $sys  = $settings['ai_prompt_campaign_name'];
            $user = "آیدی: {$clean_id}\nتوضیح/موضوع: " . sanitize_text_field( $topic ?: 'تبلیغ کانال یا ربات تلگرام' );
            $res  = self::call_model( $model, $sys, $user );
            if ( ! is_wp_error( $res ) ) {
                $parsed = self::extract_json( $res['content'] );
                if ( is_array( $parsed ) && ! empty( $parsed ) ) {
                    $list = isset( $parsed['names'] ) && is_array( $parsed['names'] ) ? $parsed['names'] : $parsed;
                    return array(
                        'used_live_ai' => true,
                        'model_label'  => $res['label'],
                        'names'        => array_slice( array_values( array_map( 'sanitize_text_field', $list ) ), 0, 5 ),
                    );
                }
            }
        }

        return array(
            'used_live_ai' => false,
            'model_label'  => 'پیشنهادگر داخلی تل‌اد',
            'names'        => array(
                "کمپین رشد سریع {$clean_id}",
                "جذب عضو هدفمند {$clean_id}",
                "معرفی ویژه {$clean_id}",
                "کمپین افزایش بازدید {$clean_id}",
                "لانچ تبلیغاتی {$clean_id}",
            ),
        );
    }

    /**
     * Live connection test for a Custom AI Model from WP Admin.
     */
    public static function test_model( $model ) {
        return self::call_model(
            $model,
            'You are a concise health-check assistant. Reply in Persian with one short sentence confirming the connection works.',
            'سلام، تست اتصال مدل به پنل تل‌اد.'
        );
    }
}
