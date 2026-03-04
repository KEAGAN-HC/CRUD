<?php
/**
 * Customer processing order email - Custom Otium Template
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates\Emails
 * @version 9.9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Obtenemos variables del pedido
$customer_name = $order->get_billing_first_name() ? $order->get_billing_first_name() : 'Customer';
$order_number  = $order->get_order_number();

/*
 * @hooked WC_Emails::email_header() Output the email header
 */
?>

<table width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#FFFFFF" style="font-family: Arial, Helvetica, sans-serif;">
    <tbody>
        <tr>
            <td width="100%" valign="top" align="center">
                
                <table width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#333333" style="max-width: 600px;">
                    <tbody>
                        <tr>
                            <td align="center" style="padding: 30px 20px 20px; text-align: center;">
                                <img align="center" src="https://loscabostransfers.com/wp-content/uploads/2024/02/Los-Cabos-Transfers-logo-white.png" border="0" style="display: block; margin: 0 auto; max-width: 100%; height: auto;">
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 10px 20px; text-align: center;">
                                <span style="color: #cccccc; font-size: 28px; line-height: 34px;">Thank you very much <?php echo esc_html( $customer_name ); ?></span><br>
                                <span style="color: #cccccc; font-size: 28px; line-height: 34px;">your reservation is confirmed.</span>
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 30px 20px; text-align: center;">
                                <span style="color: #cccccc; font-size: 16px;">Confirmation number:</span><br>
                                <span style="color: #ffffff; font-size: 32px; font-weight: 700;"><?php echo esc_html( $order_number ); ?></span>
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 10px 20px 30px; text-align: center;">
                                <span style="font-size: 16px; color: #cccccc;">Please save this information to show to our airport or hotel staff.</span><br><br>
                                <span style="font-size: 16px; color: #f58334; font-weight: bold;">MORE INFORMATION AT THE END</span>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <table width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#ffffff" style="max-width: 600px;">
                    <tbody>
                        <tr>
                            <td style="padding: 30px 20px 10px;">
                                <div style="text-align: center; color: #1567b0;">
                                    <span style="font-size: 24px;">Reservation summary</span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <table width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#ffffff" style="max-width: 600px;">
                    <tbody>
                        <tr>
                            <td style="padding: 20px;">
                                <?php
                                $items = $order->get_items();

                                foreach ( $items as $item_id => $item ) {
                                    $raw_item_name = $item->get_name(); 
                                    ?>
                                    
                                    <table width="100%" cellspacing="0" cellpadding="0" border="0" style="margin-bottom: 15px;">
                                        <tr>
                                            <td style="background-color: #eeeeee; border-radius: 25px; padding: 12px 20px; text-align: left;">
                                                <img src="https://www.otiumtour.com/img/confirmation/icon-tansfer.png" width="20" style="vertical-align: middle; margin-right: 15px;">
                                                <span style="font-size: 16px; color: #555555; vertical-align: middle; font-weight: bold;">
                                                    Transfers Product
                                                </span>
                                            </td>
                                        </tr>
                                    </table>

                                    <table width="100%" cellspacing="0" cellpadding="0" border="0" style="margin-bottom: 40px;">
                                        <tr>
                                            <td style="padding: 0 10px; font-size: 14px; line-height: 22px; color: #333333; word-break: break-word;">
                                                <?php
                                                // --- FASE 1: METADATOS TRADUCIDOS (From, To, Vehicle) ---
                                                $formatted_meta_data = $item->get_formatted_meta_data( '_', true );
                                                $key_translations = array(
                                                    'transfers_pa_destination_from' => 'From',
                                                    'transfers_pa_destination_to'   => 'To',
                                                    'transfers_pa_transport_type'   => 'Vehicle'
                                                );

                                                if ( ! empty( $formatted_meta_data ) ) {
                                                    foreach ( $formatted_meta_data as $meta_id => $meta ) {
                                                        $display_key   = wp_strip_all_tags( $meta->display_key );
                                                        $display_value = $meta->display_value;

                                                        if ( strpos( $display_key, 'booking_id' ) !== false || strpos( $display_key, 'Booking ID' ) !== false ) {
                                                            continue;
                                                        }

                                                        if ( array_key_exists( $display_key, $key_translations ) ) {
                                                            $display_key = $key_translations[ $display_key ];
                                                        }

                                                        if ( in_array( $display_key, array('From', 'To', 'Vehicle') ) && is_numeric( wp_strip_all_tags( $display_value ) ) ) {
                                                            $numeric_id = (int) wp_strip_all_tags( $display_value );
                                                            $translated_name = '';

                                                            $post_title = get_the_title( $numeric_id );
                                                            if ( ! empty( $post_title ) && $numeric_id != $post_title ) { $translated_name = $post_title; }

                                                            if ( empty( $translated_name ) ) {
                                                                $term = get_term( $numeric_id );
                                                                if ( $term && ! is_wp_error( $term ) ) { $translated_name = $term->name; }
                                                            }

                                                            if ( empty( $translated_name ) ) {
                                                                global $wpdb;
                                                                $db_term = $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$wpdb->terms} WHERE term_id = %d", $numeric_id ) );
                                                                if ( ! empty( $db_term ) ) { $translated_name = $db_term; }
                                                            }

                                                            if ( ! empty( $translated_name ) ) { $display_value = $translated_name; }
                                                        }

                                                        echo '<span style="display:block; margin-bottom:5px;"><strong>' . esc_html( $display_key ) . ':</strong> ' . wp_kses_post( force_balance_tags( $display_value ) ) . '</span>';
                                                    }
                                                }

                                                // --- FASE 2: RESCATAR FECHA Y PASAJEROS DEL NOMBRE DEL TEMA ---
                                                $theme_filtered_name = apply_filters( 'woocommerce_order_item_name', $raw_item_name, $item, false );
                                                $extra_info_html = str_replace( $raw_item_name, '', $theme_filtered_name );
                                                
                                                // Reemplazamos los saltos de línea HTML por un separador seguro (|||)
                                                $extra_info_html = preg_replace( '/<br\s*\/?>/i', '|||', $extra_info_html );
                                                $extra_info_html = str_replace( array( "\n", "\r" ), '|||', $extra_info_html );
                                                
                                                $clean_text = strip_tags( $extra_info_html );
                                                $extra_lines = explode( '|||', $clean_text );
                                                
                                                foreach ( $extra_lines as $line ) {
                                                    // Limpiamos la línea de espacios raros y de la cantidad (ej: "x 1")
                                                    $line = trim( preg_replace( '/&nbsp;|\xc2\xa0/', '', $line ) );
                                                    $line = preg_replace( '/×\s*\d+/', '', $line );
                                                    
                                                    if ( empty( $line ) ) continue;

                                                    if ( stripos( $line, 'on ' ) === 0 ) {
                                                        $clean_date = substr( $line, 3 );
                                                        echo '<span style="display:block; margin-bottom:5px;"><strong>Date:</strong> ' . esc_html( ucfirst( $clean_date ) ) . '</span>';
                                                    } elseif ( strpos( $line, ':' ) !== false ) {
                                                        $parts = explode( ':', $line, 2 );
                                                        echo '<span style="display:block; margin-bottom:5px;"><strong>' . esc_html( trim( $parts[0] ) ) . ':</strong> ' . esc_html( trim( $parts[1] ) ) . '</span>';
                                                    } else {
                                                        echo '<span style="display:block; margin-bottom:5px;">' . esc_html( $line ) . '</span>';
                                                    }
                                                }

                                                // --- FASE 3: IMPRIMIR DATOS DEL CLIENTE ---
                                                if ( is_callable( array( $order, 'get_billing_first_name' ) ) ) {
                                                    
                                                    // CAZA-TELÉFONOS
                                                    $phone = $order->get_billing_phone();
                                                    if ( empty( $phone ) ) { $phone = $order->get_meta('_billing_phone'); }
                                                    if ( empty( $phone ) ) { $phone = $order->get_meta('billing_phone'); }
                                                    
                                                    // CAZA-PASAPORTE (Por si tienes un campo personalizado)
                                                    $passport = $order->get_meta('_billing_passport');
                                                    if ( empty( $passport ) ) { $passport = $order->get_meta('billing_passport'); }

                                                    echo '<br>'; 
                                                    echo '<span style="display:block; margin-bottom:5px;"><strong>Holder:</strong> ' . esc_html( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) . '</span>';
                                                    echo '<span style="display:block; margin-bottom:5px;"><strong>Email:</strong> ' . esc_html( $order->get_billing_email() ) . '</span>';
                                                    
                                                    if ( ! empty( $passport ) ) {
                                                        echo '<span style="display:block; margin-bottom:5px;"><strong>Passport:</strong> ' . esc_html( $passport ) . '</span>';
                                                    }
                                                    
                                                    echo '<span style="display:block; margin-bottom:5px;"><strong>Phone:</strong> ' . esc_html( $phone ) . '</span>';
                                                    
                                                    if ( is_callable( array( $order, 'get_customer_note' ) ) && $order->get_customer_note() ) {
                                                        echo '<br><span style="display:block; margin-bottom:5px;"><strong>Comments:</strong> ' . esc_html( $order->get_customer_note() ) . '</span>';
                                                    }
                                                }
                                                ?>
                                            </td>
                                        </tr>
                                    </table>

                                <?php } // Fin del ciclo foreach ?>
                            </td>
                        </tr>
                    </tbody>
                </table>

                

                <table width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#EBEBEB" style="max-width: 600px;">
                    <tbody>
                        <tr>
                            <td style="padding: 30px 20px; color: #666666; font-size: 12px; line-height: 18px;">
                                <strong>IMPORTANT INFORMATION</strong><br><br>
                                After you have arrived at the airport, gone through customs, and collected your luggage; please look for the OTIUM INTERNATIONAL team at the Tour Operators area. Our staff will be waiting for you.<br><br>
                                The waiting time for passengers at the airport upon arrival will be a maximum of 40 minutes from the time the first passenger shows up.<br><br>
                                To coordinate the pick-up time for your departure transfer, please contact your OTIUM INTERNATIONAL representative at the hotel, with your return airline ticket.<br><br>
                                The waiting time for passengers at the hotel for the transfer out is 5 minutes in share service and 20 minutes in private service, after the coordinated pick up time.<br><br>
                                To receive your excursion ticket, please show this voucher to your OTIUM INTERNATIONAL representative at the hotel via mobile device or printed.<br><br>
                                If you cannot contact your OTIUM INTERNATIONAL representative at the hotel, please contact our 24-hour customer service line. Dominican Republic: 1 809 696-9397, México: 52 (998) 275 8195.<br><br>
                                Should you need to make any changes or cancellations to your travel itinerary please write us via this email address: <a href="mailto:econtact@otiumtour.com" style="color: #666666; word-break: break-all;">econtact@otiumtour.com</a><br><br>
                                <a href="https://www.otiumtour.com/docs/EN_INFO_OTIUM.pdf" style="color: #1567b0; font-weight: bold; text-decoration: none;">ARRIVAL PROCEDURES</a>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <table width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#333333" style="max-width: 600px;">
                    <tbody>
                        <tr>
                            <td align="center" style="padding: 30px 20px 10px; text-align: center;">
                                <img src="https://www.otiumtour.com/img/review/image-5.png" width="86" style="max-width: 86px; display: block; margin: 0 auto; height: auto;">
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 10px 20px; text-align: center;">
                                <a href="https://www.facebook.com/otiuminternational" style="display: inline-block; margin: 0 5px;"><img src="https://www.otiumtour.com/img/review/image-2.png" width="40" alt="Facebook"></a>
                                <a href="https://www.youtube.com/@otiumtour8575" style="display: inline-block; margin: 0 5px;"><img src="https://www.otiumtour.com/img/review/image-7.png" width="40" alt="Youtube"></a>
                                <a href="http://www.linkedin.com/in/otiuminternational" style="display: inline-block; margin: 0 5px;"><img src="https://www.otiumtour.com/img/review/image-6.png" width="40" alt="LinkedIn"></a>
                                <a href="https://www.instagram.com/otiuminternational" style="display: inline-block; margin: 0 5px;"><img src="https://www.otiumtour.com/img/review/image-1.png" width="40" alt="Instagram"></a>
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 20px 20px 30px; text-align: center; color: #999999; font-size: 11px; line-height: 16px;">
                                Avenida España, Plaza Brisas de Bávaro, Local 108,<br>
                                Bávaro - Punta Cana, República Dominicana.<br>
                                ©OTIUM INTERNATIONAL. All Rights Reserved.<br><br>
                                <a href="https://tucard.mitur.gob.do/profile?userId=1079"><img src="https://www.otiumtour.com/img/review/image-4.png" border="0" style="max-width: 100%; height: auto;"></a>
                            </td>
                        </tr>
                    </tbody>
                </table>

            </td>
        </tr>
    </tbody>
</table>
<?php
/**
 * Opcional: Contenido adicional definido en los ajustes del correo
 */
if ( $additional_content ) {
    echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

/*
 * @hooked WC_Emails::email_footer() Output the email footer
 */
do_action( 'woocommerce_email_footer', $email );
?>