<?php
/**
 * TelAd Support Tickets (User <-> Admin messaging).
 *
 * @package TelAd
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function telad_ticket_categories() {
    return array(
        'general'   => 'عمومی',
        'payments'  => 'مالی و پرداخت',
        'campaigns' => 'کمپین و تبلیغات',
        'technical' => 'فنی و خطاها',
        'suggestion'=> 'پیشنهاد و انتقاد',
    );
}

function telad_ticket_priorities() {
    return array(
        'low'    => 'کم',
        'normal' => 'متوسط',
        'high'   => 'بالا / فوری',
    );
}

/**
 * Create a new ticket + first message.
 */
function telad_ticket_create( $user_id, $subject, $category, $priority, $message ) {
    global $wpdb;
    $subject  = mb_substr( sanitize_text_field( $subject ), 0, 180, 'UTF-8' );
    $message  = sanitize_textarea_field( $message );
    $category = array_key_exists( $category, telad_ticket_categories() ) ? $category : 'general';
    $priority = array_key_exists( $priority, telad_ticket_priorities() ) ? $priority : 'normal';

    if ( '' === $subject || '' === trim( $message ) ) {
        return new WP_Error( 'invalid_ticket', 'موضوع و متن پیام تیکت الزامی است.', array( 'status' => 400 ) );
    }

    $wpdb->insert( $wpdb->prefix . 'telad_tickets', array(
        'user_id'       => (int) $user_id,
        'subject'       => $subject,
        'category'      => $category,
        'priority'      => $priority,
        'status'        => 'pending',
        'last_reply_by' => 'user',
        'user_unread'   => 0,
        'admin_unread'  => 1,
        'created_at'    => current_time( 'mysql' ),
        'updated_at'    => current_time( 'mysql' ),
    ) );

    $tid = (int) $wpdb->insert_id;
    if ( ! $tid ) {
        return new WP_Error( 'db_error', 'ثبت تیکت در دیتابیس ناموفق بود.', array( 'status' => 500 ) );
    }

    $wpdb->insert( $wpdb->prefix . 'telad_ticket_messages', array(
        'ticket_id'  => $tid,
        'user_id'    => (int) $user_id,
        'is_admin'   => 0,
        'message'    => $message,
        'created_at' => current_time( 'mysql' ),
    ) );

    do_action( 'telad_ticket_created', $tid, (int) $user_id, $subject );

    return $tid;
}

/**
 * Reply to a ticket (from user or admin).
 */
function telad_ticket_reply( $ticket_id, $message, $is_admin = false, $user_id = 0 ) {
    global $wpdb;
    $ticket_id = (int) $ticket_id;
    $message   = sanitize_textarea_field( $message );

    if ( '' === trim( $message ) ) {
        return new WP_Error( 'empty_message', 'متن پاسخ نمی‌تواند خالی باشد.', array( 'status' => 400 ) );
    }

    $tickets = $wpdb->prefix . 'telad_tickets';
    $ticket  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tickets} WHERE id = %d", $ticket_id ), ARRAY_A );
    if ( ! $ticket ) {
        return new WP_Error( 'ticket_not_found', 'تیکت پیدا نشد.', array( 'status' => 404 ) );
    }

    $wpdb->insert( $wpdb->prefix . 'telad_ticket_messages', array(
        'ticket_id'  => $ticket_id,
        'user_id'    => $is_admin ? (int) $user_id : (int) $ticket['user_id'],
        'is_admin'   => $is_admin ? 1 : 0,
        'message'    => $message,
        'created_at' => current_time( 'mysql' ),
    ) );

    $wpdb->update(
        $tickets,
        array(
            'status'        => $is_admin ? 'answered' : 'pending',
            'last_reply_by' => $is_admin ? 'admin' : 'user',
            'user_unread'   => $is_admin ? ( (int) $ticket['user_unread'] + 1 ) : 0,
            'admin_unread'  => $is_admin ? 0 : ( (int) $ticket['admin_unread'] + 1 ),
            'updated_at'    => current_time( 'mysql' ),
        ),
        array( 'id' => $ticket_id )
    );

    do_action( 'telad_ticket_replied', $ticket_id, (bool) $is_admin, (int) $ticket['user_id'], $message );

    return true;
}

/**
 * Format a ticket row for the frontend.
 */
function telad_ticket_format( $t ) {
    global $wpdb;
    $cats   = telad_ticket_categories();
    $status = telad_ticket_status_labels();
    $prio   = telad_ticket_priorities();

    $last = $wpdb->get_var( $wpdb->prepare( "SELECT message FROM {$wpdb->prefix}telad_ticket_messages WHERE ticket_id = %d ORDER BY id DESC LIMIT 1", (int) $t['id'] ) );

    return array(
        'id'             => (int) $t['id'],
        'code'           => 'TKT-' . ( 1000 + (int) $t['id'] ),
        'subject'        => $t['subject'],
        'category'       => $t['category'],
        'category_label' => $cats[ $t['category'] ] ?? $t['category'],
        'priority'       => $t['priority'],
        'priority_label' => $prio[ $t['priority'] ] ?? $t['priority'],
        'status'         => $t['status'],
        'status_label'   => $status[ $t['status'] ] ?? $t['status'],
        'user_unread'    => (int) $t['user_unread'],
        'admin_unread'   => (int) $t['admin_unread'],
        'last_reply_by'  => $t['last_reply_by'],
        'created_at'     => $t['created_at'],
        'created_jalali' => telad_format_jalali( $t['created_at'] ),
        'updated_jalali' => telad_format_jalali( $t['updated_at'] ),
        'last_message'   => $last ? mb_substr( $last, 0, 140, 'UTF-8' ) : '',
    );
}

/**
 * Get a ticket thread (messages).
 */
function telad_ticket_thread( $ticket_id ) {
    global $wpdb;
    $rows = $wpdb->get_results(
        $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}telad_ticket_messages WHERE ticket_id = %d ORDER BY id ASC", (int) $ticket_id ),
        ARRAY_A
    );

    return array_map( function ( $m ) {
        $u = $m['user_id'] ? get_userdata( (int) $m['user_id'] ) : null;
        return array(
            'id'             => (int) $m['id'],
            'is_admin'       => (int) $m['is_admin'],
            'author'         => (int) $m['is_admin'] ? 'پشتیبانی ' . get_bloginfo( 'name' ) : ( $u ? $u->display_name : 'کاربر' ),
            'message'        => $m['message'],
            'created_jalali' => telad_format_jalali( $m['created_at'] ),
            'created_time'   => gmdate( 'H:i', strtotime( $m['created_at'] ) + 12600 ),
        );
    }, $rows );
}
