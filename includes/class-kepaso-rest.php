<?php
/**
 * REST API Endpoints for Kepaso Analytics.
 *
 * Public delivery & tracking endpoints:
 * - GET  /wp-json/kepaso/v1/slot/{slug} : Serves active banner embed JS or headless JSON.
 * - POST /wp-json/kepaso/v1/t           : Collects cookieless viewability beacons (POST-only, validated against DB).
 * - GET  /wp-json/kepaso/v1/k/{slug}    : Records verified clicks and redirects to the destination URL.
 *
 * Authenticated admin endpoints (require manage_options capability):
 * - GET  /wp-json/kepaso/v1/admin/analytics : Returns dashboard analytics JSON for any date range.
 * - POST /wp-json/kepaso/v1/admin/prefs     : Saves chart display preferences for the current admin user.
 *
 * @package Kepaso_Analytics
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Kepaso_REST
 */
class Kepaso_REST {

	/**
	 * Hook REST route registration.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register all Kepaso Analytics REST routes.
	 */
	public static function register_routes() {
		// Intentionally public: delivers active banner creative to anonymous website visitors.
		register_rest_route(
			'kepaso/v1',
			'/slot/(?P<slug>[a-zA-Z0-9_-]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'serve_slot' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'slug'   => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_title',
					),
					'format' => array(
						'required'          => false,
						'default'           => 'js',
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => function ( $val ) {
							return in_array( (string) $val, array( 'js', 'json', '' ), true );
						},
					),
				),
			)
		);

		// Intentionally public: receives cookieless impression and viewability beacons from embedded banners.
		// Protected by POST-only method, strict schema validation, active placement+creative DB ownership checks,
		// allowlisted event types, preview-URL filtering, bot filtering, and REMOTE_ADDR rate limiting.
		register_rest_route(
			'kepaso/v1',
			'/t',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'collect_beacon' ),
				'permission_callback' => '__return_true',
			)
		);

		// Intentionally public: server-side tracked redirect for Web banners and Telegram click links.
		register_rest_route(
			'kepaso/v1',
			'/k/(?P<slug>[a-zA-Z0-9_-]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'tracked_redirect' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'slug' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_title',
					),
					'c'    => array(
						'required'          => false,
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		// Admin-only dashboard analytics endpoint supporting preset windows, All Time, and custom date bounds.
		register_rest_route(
			'kepaso/v1',
			'/admin/analytics',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'admin_analytics' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				'args'                => array(
					'placement_id' => array(
						'required'          => false,
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'range'        => array(
						'required'          => false,
						'default'           => '7d',
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => function ( $val ) {
							return in_array( (string) $val, array( '7d', '14d', '30d', '90d', '365d', 'all', 'custom' ), true );
						},
					),
					'start_date'   => array(
						'required'          => false,
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'end_date'     => array(
						'required'          => false,
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// Admin-only chart display preference endpoint.
		register_rest_route(
			'kepaso/v1',
			'/admin/prefs',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'save_user_prefs' ),
				'permission_callback' => array( __CLASS__, 'can_manage_analytics' ),
				'args'                => array(
					'chart_style' => array(
						'required'          => false,
						'default'           => 'bar',
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => function ( $val ) {
							return in_array( (string) $val, array( 'bar', 'line', 'area' ), true );
						},
					),
					'chart_mode'  => array(
						'required'          => false,
						'default'           => 'timeline',
						'sanitize_callback' => 'sanitize_key',
						'validate_callback' => function ( $val ) {
							return in_array( (string) $val, array( 'timeline', 'hourly' ), true );
						},
					),
				),
			)
		);
	}

	/**
	 * Permission callback for admin REST routes.
	 *
	 * @return bool
	 */
	public static function can_manage_analytics() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Serve universal CSS-isolated 2-line embed JavaScript or headless JSON (`?format=json`).
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|void
	 */
	public static function serve_slot( WP_REST_Request $request ) {
		$slug      = sanitize_title( (string) $request['slug'] );
		$format    = sanitize_key( (string) $request->get_param( 'format' ) );
		$placement = Kepaso_DB::get_placement( $slug );

		header( 'Access-Control-Allow-Origin: *' );
		header( 'Cache-Control: public, max-age=60' );

		if ( ! $placement || 'active' !== $placement->status || 'web' !== $placement->channel ) {
			if ( 'json' === $format ) {
				return new WP_REST_Response( array( 'active' => false ), 200 );
			}
			header( 'Content-Type: application/javascript; charset=utf-8' );
			echo '/* Kepaso Analytics: placement inactive */';
			exit;
		}

		$creative = Kepaso_DB::get_active_creative( $placement );
		if ( ! $creative || empty( $creative->desktop_url ) ) {
			if ( 'json' === $format ) {
				return new WP_REST_Response( array( 'active' => false ), 200 );
			}
			header( 'Content-Type: application/javascript; charset=utf-8' );
			echo '/* Kepaso Analytics: no active creative */';
			exit;
		}

		$beacon_url = rest_url( 'kepaso/v1/t' );
		$click_url  = add_query_arg(
			array( 'c' => (int) $creative->id ),
			rest_url( 'kepaso/v1/k/' . rawurlencode( $placement->slug ) )
		);

		$payload = array(
			'active'       => true,
			'placement_id' => (int) $placement->id,
			'slug'         => (string) $placement->slug,
			'creative_id'  => (int) $creative->id,
			'desktop_url'  => esc_url_raw( (string) $creative->desktop_url ),
			'mobile_url'   => ! empty( $creative->mobile_url ) ? esc_url_raw( (string) $creative->mobile_url ) : esc_url_raw( (string) $creative->desktop_url ),
			'alt_text'     => ! empty( $creative->alt_text ) ? sanitize_text_field( (string) $creative->alt_text ) : sanitize_text_field( (string) $placement->title ),
			'click_url'    => esc_url_raw( $click_url ),
			'beacon_url'   => esc_url_raw( $beacon_url ),
			'breakpoint'   => 767,
		);

		if ( 'json' === $format ) {
			return new WP_REST_Response( $payload, 200 );
		}

		header( 'Content-Type: application/javascript; charset=utf-8' );
		$json = wp_json_encode( $payload );

		echo "(function(){var d={$json};"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-encoded payload served as application/javascript.
		echo "function mount(){var els=document.querySelectorAll('[data-kepaso=\"'+d.slug+'\"]:not([data-kp-ok])');";
		echo "if(!els.length)return;els.forEach(function(el){el.setAttribute('data-kp-ok','1');";
		echo "el.style.cssText='box-sizing:border-box;display:block;width:100%;max-width:100%;overflow:hidden;margin:0 auto;padding:0;text-align:center;line-height:0;';";
		echo "var a=document.createElement('a');a.href=d.click_url;a.target='_blank';a.rel='sponsored noopener noreferrer';a.style.cssText='display:inline-block;max-width:100%;border:0;text-decoration:none;line-height:0;';";
		echo "var pic=document.createElement('picture');pic.style.cssText='display:block;max-width:100%;';";
		echo "if(d.mobile_url&&d.mobile_url!==d.desktop_url){var s=document.createElement('source');s.media='(max-width:'+d.breakpoint+'px)';s.srcset=d.mobile_url;pic.appendChild(s);}";
		echo "var img=document.createElement('img');img.src=d.desktop_url;img.alt=d.alt_text;img.loading='lazy';img.style.cssText='display:block;max-width:100%;width:auto;height:auto;margin:0 auto;border:0;';";
		echo "pic.appendChild(img);a.appendChild(pic);el.appendChild(a);";
		echo "function send(ev,ms){var p=JSON.stringify({p:d.placement_id,c:d.creative_id,e:ev,ms:ms||0,u:location.href,r:document.referrer||''});";
		echo "if(navigator.sendBeacon){navigator.sendBeacon(d.beacon_url,new Blob([p],{type:'text/plain'}));}else{fetch(d.beacon_url,{method:'POST',body:p,keepalive:true,mode:'cors'}).catch(function(){});}}";
		echo "send('load',0);";
		echo "var vSent=false,visStart=0,totalMs=0,timer=null;";
		echo "if('IntersectionObserver' in window){var io=new IntersectionObserver(function(entries){entries.forEach(function(en){";
		echo "if(en.isIntersecting&&en.intersectionRatio>=0.5){if(!visStart)visStart=Date.now();if(!vSent&&!timer){timer=setTimeout(function(){vSent=true;send('viewable',1000);},1000);}}";
		echo "else{if(timer){clearTimeout(timer);timer=null;}if(visStart){totalMs+=(Date.now()-visStart);visStart=0;}}";
		echo "});},{threshold:[0,0.5]});io.observe(a);}";
		echo "window.addEventListener('pagehide',function(){if(visStart){totalMs+=(Date.now()-visStart);visStart=0;}if(vSent&&totalMs>1500){send('duration',Math.min(totalMs,300000));}});";
		echo "});}";
		echo "if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',mount);}else{mount();}";
		echo "})();";
		exit;
	}

	/**
	 * Collect validated cookieless viewability beacons (`POST /wp-json/kepaso/v1/t`).
	 * Clicks are recorded server-side only via `/k/{slug}` and are not accepted here.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function collect_beacon( WP_REST_Request $request ) {
		header( 'Access-Control-Allow-Origin: *' );
		header( 'Cache-Control: no-store, no-cache, must-revalidate' );

		$raw = (string) $request->get_body();
		if ( strlen( $raw ) > 4096 ) {
			return new WP_REST_Response( array( 'ok' => false ), 413 );
		}

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			$data = $request->get_params();
		}

		$placement_id = isset( $data['p'] ) ? absint( $data['p'] ) : 0;
		$creative_id  = isset( $data['c'] ) ? absint( $data['c'] ) : 0;
		$event_type   = isset( $data['e'] ) ? sanitize_key( (string) $data['e'] ) : '';
		$duration_ms  = isset( $data['ms'] ) ? min( 300000, absint( $data['ms'] ) ) : 0;
		$raw_url      = isset( $data['u'] ) ? esc_url_raw( (string) $data['u'], array( 'http', 'https' ) ) : '';
		$raw_ref      = isset( $data['r'] ) ? esc_url_raw( (string) $data['r'], array( 'http', 'https' ) ) : '';

		// Allowlist strictly viewability telemetry events; clicks are only tracked via server redirect.
		if ( $placement_id <= 0 || $creative_id <= 0 || ! in_array( $event_type, array( 'load', 'viewable', 'duration' ), true ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 400 );
		}

		// Verify placement exists, is active, and owns the submitted creative ID.
		$placement = Kepaso_DB::get_placement( $placement_id );
		if ( ! $placement || 'active' !== $placement->status || 'web' !== $placement->channel ) {
			return new WP_REST_Response( array( 'ok' => false ), 404 );
		}

		if ( ! Kepaso_DB::creative_belongs_to_placement( $placement_id, $creative_id ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 400 );
		}

		// Exclude WordPress/Elementor builder previews.
		if ( Kepaso_Privacy::is_preview_url( $raw_url ) ) {
			return new WP_REST_Response( array( 'ok' => true, 'ignored' => 'preview' ), 200 );
		}

		$ua           = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$visitor_hash = Kepaso_Privacy::visitor_hash( $placement_id, $ua );

		// Enforce per-visitor-per-placement rate limit (using REMOTE_ADDR-derived hash, zero transients).
		if ( Kepaso_DB::is_rate_limited( $placement_id, $visitor_hash, 20 ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'reason' => 'rate_limited' ), 429 );
		}

		$settings   = kepaso_get_settings();
		$is_bot     = ! empty( $settings['bot_filter_enabled'] ) && Kepaso_Privacy::is_bot( $ua );
		$clean_url  = Kepaso_Privacy::canonicalize_url( $raw_url );
		$ref_domain = $raw_ref ? (string) wp_parse_url( $raw_ref, PHP_URL_HOST ) : '';
		$country    = Kepaso_Privacy::resolve_local_country();

		if ( $is_bot ) {
			if ( 'load' === $event_type ) {
				Kepaso_DB::log_event(
					array(
						'placement_id'    => $placement_id,
						'creative_id'     => $creative_id,
						'event_type'      => 'bot_view',
						'visitor_hash'    => $visitor_hash,
						'page_url'        => $clean_url,
						'referrer_domain' => $ref_domain,
						'source_channel'  => 'web',
						'device_class'    => 'bot',
						'os_name'         => 'Other',
						'country'         => $country,
					)
				);
			}
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}

		$device = Kepaso_Privacy::parse_device_group( $ua );

		Kepaso_DB::log_event(
			array(
				'placement_id'     => $placement_id,
				'creative_id'      => $creative_id,
				'event_type'       => $event_type,
				'view_duration_ms' => $duration_ms,
				'visitor_hash'     => $visitor_hash,
				'page_url'         => $clean_url,
				'referrer_domain'  => $ref_domain,
				'source_channel'   => 'web',
				'device_class'     => $device['device_class'],
				'os_name'          => $device['os_name'],
				'country'          => $country,
			)
		);

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Tracked click redirect endpoint (`GET /wp-json/kepaso/v1/k/{slug}`) for Web and Telegram.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|void
	 */
	public static function tracked_redirect( WP_REST_Request $request ) {
		$slug      = sanitize_title( (string) $request['slug'] );
		$placement = Kepaso_DB::get_placement( $slug );

		if ( ! $placement || empty( $placement->destination_url ) ) {
			return new WP_REST_Response( array( 'error' => 'Not found' ), 404 );
		}

		$dest = esc_url_raw( (string) $placement->destination_url, array( 'http', 'https' ) );
		if ( '' === $dest ) {
			return new WP_REST_Response( array( 'error' => 'Invalid destination' ), 400 );
		}

		if ( 'active' === $placement->status ) {
			$settings     = kepaso_get_settings();
			$ua           = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
			$visitor_hash = Kepaso_Privacy::visitor_hash( (int) $placement->id, $ua );
			$is_bot       = ! empty( $settings['bot_filter_enabled'] ) && Kepaso_Privacy::is_bot( $ua );
			$creative_id  = absint( $request->get_param( 'c' ) );
			if ( $creative_id > 0 && ! Kepaso_DB::creative_belongs_to_placement( (int) $placement->id, $creative_id ) ) {
				$creative_id = (int) $placement->active_creative_id;
			}

			$raw_ref    = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ), array( 'http', 'https' ) ) : '';
			$clean_ref  = Kepaso_Privacy::canonicalize_url( $raw_ref );
			$ref_domain = $clean_ref ? (string) wp_parse_url( $clean_ref, PHP_URL_HOST ) : '';
			$country    = Kepaso_Privacy::resolve_local_country();

			if ( $is_bot ) {
				Kepaso_DB::log_event(
					array(
						'placement_id'    => (int) $placement->id,
						'creative_id'     => $creative_id,
						'event_type'      => 'bot_view',
						'visitor_hash'    => $visitor_hash,
						'page_url'        => $clean_ref,
						'referrer_domain' => $ref_domain,
						'source_channel'  => (string) $placement->channel,
						'device_class'    => 'bot',
						'os_name'         => 'Other',
						'country'         => $country,
					)
				);
			} elseif (
				! Kepaso_DB::is_duplicate_click( (int) $placement->id, $visitor_hash, (int) $settings['dup_click_window_sec'] )
				&& ! Kepaso_DB::is_rate_limited( (int) $placement->id, $visitor_hash, 20 )
			) {
				$device = Kepaso_Privacy::parse_device_group( $ua );
				Kepaso_DB::log_event(
					array(
						'placement_id'    => (int) $placement->id,
						'creative_id'     => $creative_id,
						'event_type'      => 'click',
						'visitor_hash'    => $visitor_hash,
						'page_url'        => $clean_ref,
						'referrer_domain' => $ref_domain,
						'source_channel'  => (string) $placement->channel,
						'device_class'    => $device['device_class'],
						'os_name'         => $device['os_name'],
						'country'         => $country,
					)
				);
			}
		}

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Sponsor campaign destination URLs are intentionally external http/https URLs configured by administrators.
		wp_redirect( $dest, 302 );
		exit;
	}

	/**
	 * Admin-only analytics JSON endpoint (`GET /wp-json/kepaso/v1/admin/analytics`).
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function admin_analytics( WP_REST_Request $request ) {
		$placement_id = absint( $request->get_param( 'placement_id' ) );
		$range        = sanitize_key( (string) $request->get_param( 'range' ) );
		$start_date   = sanitize_text_field( (string) $request->get_param( 'start_date' ) );
		$end_date     = sanitize_text_field( (string) $request->get_param( 'end_date' ) );
		$data         = Kepaso_DB::get_analytics( $placement_id, $range, $start_date, $end_date );

		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * Admin-only user chart preference endpoint (`POST /wp-json/kepaso/v1/admin/prefs`).
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function save_user_prefs( WP_REST_Request $request ) {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return new WP_REST_Response( array( 'ok' => false ), 403 );
		}

		$prefs = array(
			'chart_style' => sanitize_key( (string) $request->get_param( 'chart_style' ) ),
			'chart_mode'  => sanitize_key( (string) $request->get_param( 'chart_mode' ) ),
		);
		update_user_meta( $user_id, 'kepaso_chart_prefs', $prefs );

		return new WP_REST_Response( array( 'ok' => true, 'prefs' => $prefs ), 200 );
	}
}
