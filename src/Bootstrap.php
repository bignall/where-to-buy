<?php
/**
 * Plugin definition: lifecycle handled by WP Foundation.
 *
 * @package WhereToBuy
 */

declare(strict_types=1);

namespace WhereToBuy;

use WhereToBuy\Admin\SettingsPage;
use WhereToBuy\Vendor\Bignall\WPFoundation\Plugin;
use WhereToBuy\Vendor\Bignall\WPFoundation\Support\Handlers\RemoteRegistrationHandler;
use WhereToBuy\Vendor\Bignall\WPFoundation\Support\Support;

final class Bootstrap {

	public const PREFIX = 'wtb';

	public const SUPPORT_URL = 'https://rbcreativesolutions.net/support/';

	public const PRIVACY_URL = 'https://rbcreativesolutions.net/privacy-policy/';

	public const REGISTER_URL = 'https://rbcreativesolutions.net/wp-json/rb-registrations/v1/register';

	/**
	 * The support box on the settings screens, with optional free registration. Shared with the
	 * other RB Creative Solutions plugins, so registering once covers them all.
	 */
	public static function support(): Support {
		return Support::make( self::SUPPORT_URL )
			->author( 'RB Creative Solutions' )
			->group( 'rb-creative-solutions' )
			->registration(
				new RemoteRegistrationHandler( self::REGISTER_URL ),
				perks: array(
					__( 'Priority email support', 'where-to-buy' ),
					__( 'Early access to new versions', 'where-to-buy' ),
					__( 'Setup tips for Where to Buy', 'where-to-buy' ),
				),
				privacyUrl: self::PRIVACY_URL,
				confirmByEmail: true
			)
			->screens(
				Items::POST_TYPE . '_page_' . SettingsPage::SLUG,
				Items::POST_TYPE . '_page_' . SettingsPage::STORES_SLUG
			);
	}

	public static function plugin( string $file ): Plugin {
		return Plugin::create( $file, self::PREFIX )
			->requires( php: '8.1', wp: '6.4' )
			->options(
				array(
					Settings::OPTION => Settings::defaults(),
					Stores::OPTION   => Stores::defaults(),
					Stores::DEFAULT_IMAGE_OPTION => 0,
				),
				merge: false
			)
			->options( array( Todo::REVIEW_OPTION => 0 ) )
			->cron( Todo::CRON_HOOK, 'daily' )
			->postTypes( Items::POST_TYPE )
			->taxonomies( Items::TAXONOMY )
			->flushRewriteRules()
			->migration( '0.2.0', array( Migrations::class, 'renamePicksToItems' ) )
			->migration( '0.3.0', array( Migrations::class, 'moveDefaultImage' ) )
			->deactivationSurvey()
			->deleteDataOnUninstall( static fn (): bool => (bool) Settings::get( 'remove_data' ) )
			->onReady( static fn ( Plugin $plugin ) => App::boot( $plugin ) )
			// On init, so its translated text isn't loaded too early.
			->onReady(
				static function ( Plugin $plugin ): void {
					add_action( 'init', static fn () => $plugin->support( self::support() ) );
				}
			);
	}
}
