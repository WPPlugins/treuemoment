<?php
/**
 * Plugin Name:       Treuemoment
 * Plugin URI:        https://treuemoment.de/hilfe.html
 * Description:       Kunden bekommen nach jeder bezahlten Bestellung einen Stempel-Link für ihre digitale Stempelkarte von Treuemoment, in der Bestell-E-Mail und auf der Danke-Seite. Rückgaben und Stornos nehmen den Stempel automatisch zurück.
 * Version:           1.1.3
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * Author:            iyBarTec
 * Author URI:        https://iybartec.de
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       treuemoment
 *
 * Regeln (gleiche Formel wie server/onlineshop.py, immer beide ändern):
 * - Der Link wird hier ausgerechnet, ohne Treuemoment zu fragen. Der Bestellabschluss hängt nie an Treuemoment.
 *   t = HMAC-SHA256(Link-Schlüssel, "ref|" + Bestell-ID)[0..32], s = HMAC-SHA256(Link-Schlüssel, t + "|" + JJJJMMTT)[0..32].
 * - An Treuemoment geht nur die Bestell-ID (Rückgabe), nie Name, E-Mail-Adresse oder Warenkorb.
 * - Die Schlüssel stehen nur in der Datenbank dieses Shops (Option ohne Autoload) und werden nie wieder angezeigt.
 */

defined( 'ABSPATH' ) || exit;

final class Treuemoment_Stempelkarte {
	const OPTION  = 'treuemoment_settings';
	const VERSION = '1.1.3';
	const RETRY   = 'treuemoment_retry_return';

	public static function init() {
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_hpos' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		add_action( 'admin_post_treuemoment_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_treuemoment_test', array( __CLASS__, 'test' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'action_links' ) );
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'email' ), 20, 4 );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'thankyou' ), 5 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'account_view' ), 20 );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'returned' ) );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'returned' ) );
		add_action( 'woocommerce_order_partially_refunded', array( __CLASS__, 'partly_returned' ) );
		add_action( self::RETRY, array( __CLASS__, 'retry' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'missing_setup_notice' ) );
	}

	public static function declare_hpos() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}

	/* ---------- Einstellungen ---------- */

	private static function settings() {
		$s = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), array( 'b' => '', 'p' => '', 'l' => '', 'k' => '', 'email' => 1, 'thanks' => 1, 'saved' => 0 ) );
	}

	private static function ready() {
		$s = self::settings();
		return $s['b'] && $s['p'] && $s['l'];
	}

	/** Einrichtungscode aus Treuemoment lesen: "TM1:" + Base64 von {"b","p","l","k"}. Nur Treuemoment-Adressen. */
	private static function parse_setup( $code ) {
		$code = trim( (string) $code );
		if ( 0 !== strpos( $code, 'TM1:' ) ) {
			return null;
		}
		$raw  = strtr( substr( $code, 4 ), '-_', '+/' );
		$json = base64_decode( $raw . str_repeat( '=', ( 4 - strlen( $raw ) % 4 ) % 4 ), true );
		$d    = $json ? json_decode( $json, true ) : null;
		if ( ! is_array( $d ) || ! isset( $d['b'], $d['p'], $d['l'], $d['k'] ) ) {
			return null;
		}
		$ok = preg_match( '#^https://([a-z0-9-]+\.)?treuemoment\.de$#', $d['b'] )
			&& preg_match( '/^[A-Z0-9]{10}$/', $d['p'] )
			&& preg_match( '/^[0-9a-f]{64}$/', $d['l'] )
			&& preg_match( '/^tm_shop_[A-Za-z0-9_-]{20,150}$/', $d['k'] );
		return $ok ? array( 'b' => $d['b'], 'p' => $d['p'], 'l' => $d['l'], 'k' => $d['k'] ) : null;
	}

	public static function menu() {
		add_submenu_page( 'woocommerce', 'Treuemoment', 'Treuemoment', 'manage_woocommerce', 'treuemoment', array( __CLASS__, 'page' ) );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=treuemoment' ) ) . '">Einstellungen</a>' );
		return $links;
	}

	public static function missing_setup_notice() {
		if ( self::ready() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false !== strpos( (string) $screen->id, 'treuemoment' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><b>Treuemoment:</b> Noch nicht eingerichtet. <a href="' . esc_url( admin_url( 'admin.php?page=treuemoment' ) ) . '">Jetzt den Einrichtungscode eintragen</a>.</p></div>';
	}

	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		$s   = self::settings();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur die Meldung nach unserer eigenen Weiterleitung, ändert nichts
		$msg = isset( $_GET['tm'] ) ? sanitize_key( wp_unslash( $_GET['tm'] ) ) : '';
		$texts = array(
			'saved'    => array( 'success', 'Gespeichert.' ),
			'badcode'  => array( 'error', 'Der Einrichtungscode ist nicht vollständig oder falsch. Kopiere ihn in Treuemoment noch einmal ganz (er beginnt mit „TM1:“).' ),
			'ok'       => array( 'success', 'Verbindung klappt: Schlüssel und Link-Schlüssel passen. Mach jetzt eine Test-Bestellung.' ),
			'off'      => array( 'warning', 'Verbindung klappt, aber in Treuemoment ist der Onlineshop noch ausgeschaltet. Schalte ihn unter „Onlineshop“ ein.' ),
			'linkbad'  => array( 'error', 'Der Schlüssel passt, aber der Link-Schlüssel nicht. Trage den neuesten Einrichtungscode aus Treuemoment ein.' ),
			'badkey'   => array( 'error', 'Treuemoment kennt den Schlüssel nicht. Erstelle in Treuemoment neue Zugangsdaten und trage den neuen Code ein.' ),
			'neterr'   => array( 'error', 'Treuemoment war nicht erreichbar. Prüfe die Internetverbindung des Servers oder versuche es später noch einmal.' ),
			'notready' => array( 'error', 'Bitte zuerst den Einrichtungscode speichern.' ),
		);
		?>
		<div class="wrap">
			<h1>Treuemoment Stempelkarte</h1>
			<?php if ( isset( $texts[ $msg ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $texts[ $msg ][0] ); ?>"><p><?php echo esc_html( $texts[ $msg ][1] ); ?></p></div>
			<?php endif; ?>
			<p>Kunden bekommen nach jeder <b>bezahlten</b> Bestellung einen Link, mit dem sie einen Stempel auf ihre Treuemoment-Karte holen. Rückgaben und Stornos nehmen den Stempel automatisch zurück.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="treuemoment_save">
				<?php wp_nonce_field( 'treuemoment_save' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="tm-setup">Einrichtungscode</label></th>
						<td>
							<?php if ( self::ready() ) : ?>
								<p><b>✓ Eingerichtet</b> (Laden-Kennung <?php echo esc_html( $s['p'] ); ?>, gespeichert am <?php echo esc_html( wp_date( 'd.m.Y', (int) $s['saved'] ) ); ?>).</p>
								<p class="description">Nur ausfüllen, wenn du neue Zugangsdaten in Treuemoment erstellt hast.</p>
							<?php endif; ?>
							<input type="password" class="large-text" id="tm-setup" name="tm_setup" autocomplete="off" spellcheck="false" placeholder="TM1:…">
							<p class="description">In Treuemoment unter <b>Onlineshop → Zugangsdaten erstellen</b>. Der Code ist geheim: nicht in E-Mails, Chats oder eine KI kopieren.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Wo erscheint der Link?</th>
						<td>
							<label><input type="checkbox" name="tm_email" value="1" <?php checked( $s['email'] ); ?>> In der Bestell-E-Mail (sobald bezahlt)</label><br>
							<label><input type="checkbox" name="tm_thanks" value="1" <?php checked( $s['thanks'] ); ?>> Auf der Danke-Seite und unter „Mein Konto → Bestellungen“</label>
						</td>
					</tr>
				</table>
				<?php submit_button( 'Speichern' ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="treuemoment_test">
				<?php wp_nonce_field( 'treuemoment_test' ); ?>
				<?php submit_button( 'Verbindung testen', 'secondary', 'submit', false ); ?>
			</form>
			<h2>So prüfst du alles</h2>
			<ol>
				<li>Klick auf „Verbindung testen“. Es muss „Verbindung klappt“ erscheinen.</li>
				<li>Mach eine Test-Bestellung und bezahle sie (oder setze sie auf „In Bearbeitung“).</li>
				<li>In der Bestell-E-Mail und auf der Danke-Seite steht jetzt „Stempel abholen“. Kopiere den Link und füge ihn in Treuemoment unter „Onlineshop → Test-Link prüfen“ ein.</li>
			</ol>
			<p>Hilfe: <a href="https://treuemoment.de/hilfe.html" target="_blank" rel="noopener">treuemoment.de/hilfe.html</a> · support@iybartec.de</p>
		</div>
		<?php
	}

	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'treuemoment_save' );
		$s    = self::settings();
		$code = isset( $_POST['tm_setup'] ) ? sanitize_text_field( wp_unslash( $_POST['tm_setup'] ) ) : '';
		$msg  = 'saved';
		if ( '' !== $code ) {
			$d = self::parse_setup( $code );
			if ( $d ) {
				$s          = array_merge( $s, $d );
				$s['saved'] = time();
			} else {
				$msg = 'badcode';
			}
		}
		$s['email']  = empty( $_POST['tm_email'] ) ? 0 : 1;
		$s['thanks'] = empty( $_POST['tm_thanks'] ) ? 0 : 1;
		update_option( self::OPTION, $s, false );
		wp_safe_redirect( admin_url( 'admin.php?page=treuemoment&tm=' . $msg ) );
		exit;
	}

	public static function test() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'treuemoment_test' );
		$msg = 'notready';
		if ( self::ready() ) {
			$s   = self::settings();
			$day = gmdate( 'Ymd' );
			$r   = self::post( '/api/shop/v1/ping', array( 'd' => $day, 's' => self::mac( $s['l'], 'ping|' . $day ) ) );
			if ( is_wp_error( $r ) ) {
				$msg = 'neterr';
			} else {
				$code = (int) wp_remote_retrieve_response_code( $r );
				$body = json_decode( wp_remote_retrieve_body( $r ), true );
				if ( 401 === $code ) {
					$msg = 'badkey';
				} elseif ( 200 !== $code || ! is_array( $body ) ) {
					$msg = 'neterr';
				} elseif ( empty( $body['linkOk'] ) ) {
					$msg = 'linkbad';
				} else {
					$msg = empty( $body['on'] ) ? 'off' : 'ok';
				}
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=treuemoment&tm=' . $msg ) );
		exit;
	}

	/* ---------- Link ---------- */

	private static function mac( $secret, $text ) {
		return substr( hash_hmac( 'sha256', $text, $secret ), 0, 32 );
	}

	/** Der Link für eine Bestellung oder '' (nicht eingerichtet, nicht bezahlt, zurückgenommen). */
	public static function link( $order ) {
		if ( ! $order instanceof WC_Order || ! self::ready() || ! $order->is_paid() || $order->get_meta( '_treuemoment_returned' ) ) {
			return '';
		}
		$s       = self::settings();
		$created = $order->get_date_created();
		$day     = $created ? $created->date( 'Ymd' ) : gmdate( 'Ymd' );
		$t       = self::mac( $s['l'], 'ref|' . $order->get_id() );
		return $s['b'] . '/#/o/' . $s['p'] . '/' . $day . '/' . $t . '/' . self::mac( $s['l'], $t . '|' . $day );
	}

	private static function box( $url ) {
		return '<div class="treuemoment-box" style="margin:20px 0;padding:16px 18px;border:2px solid #E4573D;border-radius:14px;">'
			. '<p style="margin:0 0 6px;font-weight:bold;font-size:16px;">Dein Treue-Stempel</p>'
			. '<p style="margin:0 0 12px;">Danke für deine Bestellung! Hol dir deinen Stempel auf die digitale Stempelkarte. Volle Karten bringen eine Belohnung.</p>'
			. '<p style="margin:0;"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:#D1391D;color:#ffffff;padding:10px 18px;border-radius:999px;text-decoration:none;font-weight:bold;">Stempel abholen</a></p>'
			. '<p style="margin:10px 0 0;font-size:12px;color:#555;">Der Link gilt 90 Tage und nur für dich. Bei einer Rückgabe wird der Stempel wieder entfernt.</p>'
			. '</div>';
	}

	public static function email( $order, $sent_to_admin, $plain_text, $email = null ) {
		$s = self::settings();
		if ( $sent_to_admin || ! $s['email'] ) {
			return;
		}
		$id = $email && isset( $email->id ) ? $email->id : '';
		if ( ! in_array( $id, array( 'customer_processing_order', 'customer_completed_order', 'customer_invoice', 'customer_on_hold_order' ), true ) ) {
			return;
		}
		$url = self::link( $order );
		if ( ! $url ) {
			return;
		}
		if ( $plain_text ) {
			echo "\n\nDein Treue-Stempel: Hol dir deinen Stempel auf die digitale Stempelkarte.\n" . esc_url_raw( $url ) . "\nDer Link gilt 90 Tage und nur für dich.\n\n";
		} else {
			echo wp_kses_post( self::box( $url ) );
		}
	}

	public static function thankyou( $order_id ) {
		$s = self::settings();
		if ( ! $s['thanks'] || ! self::ready() ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$url = self::link( $order );
		if ( $url ) {
			echo wp_kses_post( self::box( $url ) );
		} elseif ( ! $order->is_paid() && ! $order->get_meta( '_treuemoment_returned' ) ) {
			echo '<p class="treuemoment-wait">Deinen Treue-Stempel bekommst du per E-Mail, sobald die Zahlung bei uns eingegangen ist.</p>';
		}
	}

	public static function account_view( $order ) {
		$s = self::settings();
		if ( ! $s['thanks'] || is_wc_endpoint_url( 'order-received' ) ) {
			return;                                 // auf der Danke-Seite steht der Kasten schon
		}
		$url = self::link( $order );
		if ( $url ) {
			echo wp_kses_post( self::box( $url ) );
		}
	}

	/* ---------- Rückgabe ---------- */

	public static function returned( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! self::ready() || ! $order->get_date_paid() || $order->get_meta( '_treuemoment_returned' ) ) {
			return;                                 // nie bezahlt: es gab keinen Link
		}
		$order->update_meta_data( '_treuemoment_returned', time() );
		$order->save_meta_data();
		self::send_return( (int) $order_id, 1 );
	}

	/**
	 * Teil-Erstattung: Wir melden sie nur (einmal je Bestellung). Ob der Stempel dann zurückgeht, stellt der Laden
	 * in Treuemoment ein. Der Link bleibt hier sichtbar; eine spätere volle Erstattung oder ein Storno wirkt weiter.
	 */
	public static function partly_returned( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! self::ready() || ! $order->get_date_paid() || $order->get_meta( '_treuemoment_returned' ) || $order->get_meta( '_treuemoment_partial' ) ) {
			return;
		}
		$order->update_meta_data( '_treuemoment_partial', time() );
		$order->save_meta_data();
		self::send_return( (int) $order_id, 1, true );
	}

	public static function retry( $order_id, $attempt, $partial = false ) {
		self::send_return( (int) $order_id, (int) $attempt, (bool) $partial );
	}

	/** Kurze Wartezeit, nie den Shop aufhalten. Bei Störung bis zu 6-mal später erneut (WP-Cron). */
	private static function send_return( $order_id, $attempt, $partial = false ) {
		$r    = self::post( '/api/shop/v1/returns', array( 'order' => (string) $order_id, 'partial' => (bool) $partial ) );
		$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		if ( ( 0 === $code || 429 === $code || $code >= 500 ) && $attempt < 6 ) {
			wp_schedule_single_event( time() + 900 * $attempt, self::RETRY, array( $order_id, $attempt + 1, (bool) $partial ) );
		}
	}

	private static function post( $path, $body ) {
		$s = self::settings();
		return wp_remote_post(
			$s['b'] . $path,
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'sslverify'   => true,
				'headers'     => array(
					'Authorization' => 'Bearer ' . $s['k'],
					'Content-Type'  => 'application/json',
				),
				'body'        => wp_json_encode( $body ),
			)
		);
	}
}

Treuemoment_Stempelkarte::init();
