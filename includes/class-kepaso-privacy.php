<?php
/**
 * Privacy, Cookieless Visitor Hashing, Local Header Geo, Boolean Bot Filtering,
 * Coarse Device Classification, and URL Canonicalization for Kepaso Analytics.
 *
 * Makes zero external HTTP requests and stores zero raw IP addresses.
 *
 * @package Kepaso_Analytics
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Kepaso_Privacy
 */
class Kepaso_Privacy {

	/**
	 * Retrieve or rotate the daily cryptographic salt stored in wp_options.
	 *
	 * @return string
	 */
	public static function get_daily_salt() {
		$today  = gmdate( 'Y-m-d' );
		$stored = get_option( 'kepaso_daily_salt', array() );

		if ( is_array( $stored ) && isset( $stored['date'], $stored['salt'] ) && $stored['date'] === $today && '' !== $stored['salt'] ) {
			return (string) $stored['salt'];
		}

		$salt = wp_generate_password( 64, true, true );
		update_option(
			'kepaso_daily_salt',
			array(
				'date' => $today,
				'salt' => $salt,
			),
			false
		);

		return $salt;
	}

	/**
	 * Return the direct client IP from REMOTE_ADDR only (never trusting spoofable proxy headers).
	 * Used strictly in memory for daily salted hashing; never persisted to the database.
	 *
	 * @return string
	 */
	public static function get_ephemeral_ip() {
		if ( empty( $_SERVER['REMOTE_ADDR'] ) ) {
			return '';
		}
		$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Generate an irreversible daily-rotating SHA-256 visitor hash.
	 *
	 * @param int    $placement_id Placement ID.
	 * @param string $user_agent   Request user agent string.
	 * @return string 64-char hex hash.
	 */
	public static function visitor_hash( $placement_id, $user_agent = '' ) {
		$ip   = self::get_ephemeral_ip();
		$salt = self::get_daily_salt();
		$ua   = substr( trim( (string) $user_agent ), 0, 200 );

		return hash( 'sha256', (int) $placement_id . '|' . $ip . '|' . $ua . '|' . $salt );
	}

	/**
	 * Detect WordPress, Elementor, or builder preview URLs that should not count as live traffic.
	 *
	 * @param string $url Page URL.
	 * @return bool
	 */
	public static function is_preview_url( $url ) {
		if ( '' === $url ) {
			return false;
		}
		$lower = strtolower( $url );
		$flags = array(
			'preview=true',
			'elementor-preview=',
			'customize_changeset_uuid=',
			'wp-admin/',
			'et_fb=1',
			'fl_builder',
			'bricks=run',
		);
		foreach ( $flags as $flag ) {
			if ( false !== strpos( $lower, $flag ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Strip tracking query parameters and fragments from a URL for clean reporting.
	 *
	 * @param string $raw_url Raw URL.
	 * @return string Canonical URL up to 500 characters.
	 */
	public static function canonicalize_url( $raw_url ) {
		$raw_url = trim( (string) $raw_url );
		if ( '' === $raw_url ) {
			return '';
		}

		$parts = wp_parse_url( $raw_url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}

		$scheme = ! empty( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : 'https';
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}

		$host = strtolower( $parts['host'] );
		$path = isset( $parts['path'] ) ? $parts['path'] : '/';
		if ( '' === $path ) {
			$path = '/';
		}

		$clean = $scheme . '://' . $host . $path;
		return substr( $clean, 0, 500 );
	}

	/**
	 * Resolve country name from local server/CDN headers only (zero external HTTP requests).
	 *
	 * @return string Country display name or empty string if unavailable.
	 */
	public static function resolve_local_country() {
		$header_keys = array(
			'HTTP_CF_IPCOUNTRY',
			'GEOIP_COUNTRY_CODE',
			'HTTP_X_COUNTRY_CODE',
		);

		foreach ( $header_keys as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$code = strtoupper( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) );
				if ( 2 === strlen( $code ) && ! in_array( $code, array( 'XX', 'T1' ), true ) ) {
					$name = self::country_code_to_name( $code );
					if ( '' !== $name ) {
						return $name;
					}
				}
			}
		}

		return '';
	}

	/**
	 * Boolean bot/crawler detector used solely to filter automated traffic from human KPIs.
	 *
	 * @param string $user_agent HTTP User-Agent string.
	 * @return bool True if automated traffic.
	 */
	public static function is_bot( $user_agent ) {
		$ua = strtolower( trim( (string) $user_agent ) );
		if ( '' === $ua ) {
			return true;
		}

		$signatures = array(
			'bot',
			'crawl',
			'spider',
			'slurp',
			'mediapartners',
			'headlesschrome',
			'phantomjs',
			'puppeteer',
			'playwright',
			'selenium',
			'curl/',
			'wget/',
			'python-requests',
			'go-http-client',
			'libwww-perl',
			'telegrambot',
			'facebookexternalhit',
			'twitterbot',
			'whatsapp',
			'linkedinbot',
			'discordbot',
			'slackbot',
			'preview',
			'uptimerobot',
			'pingdom',
			'gtmetrix',
			'lighthouse',
		);

		foreach ( $signatures as $sig ) {
			if ( false !== strpos( $ua, $sig ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Classify request into coarse device class (desktop, mobile, tablet) and OS group only.
	 *
	 * @param string $user_agent HTTP User-Agent string.
	 * @return array{device_class: string, os_name: string}
	 */
	public static function parse_device_group( $user_agent ) {
		$ua = strtolower( (string) $user_agent );

		$device_class = 'desktop';
		if ( false !== strpos( $ua, 'ipad' ) || false !== strpos( $ua, 'tablet' ) || ( false !== strpos( $ua, 'android' ) && false === strpos( $ua, 'mobile' ) ) ) {
			$device_class = 'tablet';
		} elseif ( false !== strpos( $ua, 'mobile' ) || false !== strpos( $ua, 'iphone' ) || false !== strpos( $ua, 'ipod' ) || false !== strpos( $ua, 'android' ) ) {
			$device_class = 'mobile';
		}

		$os_name = 'Other';
		if ( false !== strpos( $ua, 'android' ) ) {
			$os_name = 'Android';
		} elseif ( false !== strpos( $ua, 'iphone' ) || false !== strpos( $ua, 'ipad' ) || false !== strpos( $ua, 'ipod' ) ) {
			$os_name = 'iOS';
		} elseif ( false !== strpos( $ua, 'windows' ) ) {
			$os_name = 'Windows';
		} elseif ( false !== strpos( $ua, 'mac os x' ) || false !== strpos( $ua, 'macintosh' ) ) {
			$os_name = 'macOS';
		} elseif ( false !== strpos( $ua, 'linux' ) || false !== strpos( $ua, 'cros' ) ) {
			$os_name = 'Linux';
		}

		return array(
			'device_class' => $device_class,
			'os_name'      => $os_name,
		);
	}

	/**
	 * Map ISO 3166-1 alpha-2 country code to standard country name for the bundled World Map.
	 *
	 * @param string $code Two-letter ISO country code.
	 * @return string
	 */
	public static function country_code_to_name( $code ) {
		$map = array(
			'AE' => 'United Arab Emirates',
			'AF' => 'Afghanistan',
			'AL' => 'Albania',
			'AM' => 'Armenia',
			'AO' => 'Angola',
			'AR' => 'Argentina',
			'AT' => 'Austria',
			'AU' => 'Australia',
			'AZ' => 'Azerbaijan',
			'BA' => 'Bosnia and Herzegovina',
			'BD' => 'Bangladesh',
			'BE' => 'Belgium',
			'BF' => 'Burkina Faso',
			'BG' => 'Bulgaria',
			'BI' => 'Burundi',
			'BJ' => 'Benin',
			'BO' => 'Bolivia',
			'BR' => 'Brazil',
			'BW' => 'Botswana',
			'BY' => 'Belarus',
			'CA' => 'Canada',
			'CD' => 'Democratic Republic of the Congo',
			'CF' => 'Central African Republic',
			'CG' => 'Republic of the Congo',
			'CH' => 'Switzerland',
			'CI' => 'Ivory Coast',
			'CL' => 'Chile',
			'CM' => 'Cameroon',
			'CN' => 'China',
			'CO' => 'Colombia',
			'CR' => 'Costa Rica',
			'CU' => 'Cuba',
			'CY' => 'Cyprus',
			'CZ' => 'Czech Republic',
			'DE' => 'Germany',
			'DJ' => 'Djibouti',
			'DK' => 'Denmark',
			'DO' => 'Dominican Republic',
			'DZ' => 'Algeria',
			'EC' => 'Ecuador',
			'EE' => 'Estonia',
			'EG' => 'Egypt',
			'ER' => 'Eritrea',
			'ES' => 'Spain',
			'ET' => 'Ethiopia',
			'FI' => 'Finland',
			'FR' => 'France',
			'GA' => 'Gabon',
			'GB' => 'United Kingdom',
			'GE' => 'Georgia',
			'GH' => 'Ghana',
			'GM' => 'Gambia',
			'GN' => 'Guinea',
			'GR' => 'Greece',
			'GT' => 'Guatemala',
			'HK' => 'Hong Kong',
			'HN' => 'Honduras',
			'HR' => 'Croatia',
			'HT' => 'Haiti',
			'HU' => 'Hungary',
			'ID' => 'Indonesia',
			'IE' => 'Ireland',
			'IL' => 'Israel',
			'IN' => 'India',
			'IQ' => 'Iraq',
			'IR' => 'Iran',
			'IS' => 'Iceland',
			'IT' => 'Italy',
			'JM' => 'Jamaica',
			'JO' => 'Jordan',
			'JP' => 'Japan',
			'KE' => 'Kenya',
			'KG' => 'Kyrgyzstan',
			'KH' => 'Cambodia',
			'KR' => 'South Korea',
			'KW' => 'Kuwait',
			'KZ' => 'Kazakhstan',
			'LB' => 'Lebanon',
			'LK' => 'Sri Lanka',
			'LR' => 'Liberia',
			'LT' => 'Lithuania',
			'LU' => 'Luxembourg',
			'LV' => 'Latvia',
			'LY' => 'Libya',
			'MA' => 'Morocco',
			'MD' => 'Moldova',
			'MG' => 'Madagascar',
			'ML' => 'Mali',
			'MM' => 'Myanmar',
			'MN' => 'Mongolia',
			'MX' => 'Mexico',
			'MY' => 'Malaysia',
			'MZ' => 'Mozambique',
			'NA' => 'Namibia',
			'NE' => 'Niger',
			'NG' => 'Nigeria',
			'NI' => 'Nicaragua',
			'NL' => 'Netherlands',
			'NO' => 'Norway',
			'NP' => 'Nepal',
			'NZ' => 'New Zealand',
			'OM' => 'Oman',
			'PA' => 'Panama',
			'PE' => 'Peru',
			'PH' => 'Philippines',
			'PK' => 'Pakistan',
			'PL' => 'Poland',
			'PR' => 'Puerto Rico',
			'PT' => 'Portugal',
			'PY' => 'Paraguay',
			'QA' => 'Qatar',
			'RO' => 'Romania',
			'RS' => 'Serbia',
			'RU' => 'Russia',
			'RW' => 'Rwanda',
			'SA' => 'Saudi Arabia',
			'SD' => 'Sudan',
			'SE' => 'Sweden',
			'SG' => 'Singapore',
			'SI' => 'Slovenia',
			'SK' => 'Slovakia',
			'SL' => 'Sierra Leone',
			'SN' => 'Senegal',
			'SO' => 'Somalia',
			'SS' => 'South Sudan',
			'SV' => 'El Salvador',
			'SY' => 'Syria',
			'TD' => 'Chad',
			'TG' => 'Togo',
			'TH' => 'Thailand',
			'TN' => 'Tunisia',
			'TR' => 'Turkey',
			'TW' => 'Taiwan',
			'TZ' => 'Tanzania',
			'UA' => 'Ukraine',
			'UG' => 'Uganda',
			'US' => 'United States',
			'UY' => 'Uruguay',
			'UZ' => 'Uzbekistan',
			'VE' => 'Venezuela',
			'VN' => 'Vietnam',
			'YE' => 'Yemen',
			'ZA' => 'South Africa',
			'ZM' => 'Zambia',
			'ZW' => 'Zimbabwe',
		);

		return isset( $map[ $code ] ) ? $map[ $code ] : '';
	}
}
