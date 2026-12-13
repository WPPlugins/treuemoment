<?php
/** Beim Löschen des Plugins: Einstellungen samt Schlüsseln, geplante Wiederholungen und unsere Bestell-Notizen entfernen. Nichts bleibt zurück. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

function treuemoment_uninstall() {
	global $wpdb;
	delete_option( 'treuemoment_settings' );
	wp_unschedule_hook( 'treuemoment_retry_return' );      // alle, auch die mit Bestell-ID als Argument
	$keys = array( '_treuemoment_returned', '_treuemoment_partial' );
	foreach ( $keys as $key ) {
		delete_post_meta_by_key( $key );                    // Bestellungen im alten Speicher (Beiträge)
	}
	$table = $wpdb->prefix . 'wc_orders_meta';              // Bestellungen im neuen Speicher (HPOS), dafür gibt es keine API ohne WooCommerce
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- einmalig beim Löschen
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- einmalig beim Löschen
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key IN (%s, %s)', $table, $keys[0], $keys[1] ) );
	}
}
treuemoment_uninstall();
