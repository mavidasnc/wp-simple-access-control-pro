<?php
/**
 * Modulo "area riservata".
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea;

use WPSimpleAccessControl\Admin\BlockEditor\RuleSynchronizer;
use WPSimpleAccessControl\Domain\AccessPolicy;
use WPSimpleAccessControl\Frontend\CacheHeaders;
use WPSimpleAccessControl\Frontend\ContentAccess;
use WPSimpleAccessControl\Frontend\LoginRenderer;
use WPSimpleAccessControl\Infrastructure\Container;
use WPSimpleAccessControl\Infrastructure\Repository\AccessRuleRepository;
use WPSimpleAccessControl\Logging\AccessLogger;
use WPSimpleAccessControl\ReservedArea\Account\AccountHandler;
use WPSimpleAccessControl\ReservedArea\Admin\ConfigRestController;
use WPSimpleAccessControl\ReservedArea\Admin\ReservedAreaMenu;
use WPSimpleAccessControl\ReservedArea\Blocks\BlockRegistrar;
use WPSimpleAccessControl\ReservedArea\Blocks\ContentGridBlock;
use WPSimpleAccessControl\ReservedArea\Blocks\DashboardBlock;
use WPSimpleAccessControl\ReservedArea\Blocks\LoginFormBlock;
use WPSimpleAccessControl\ReservedArea\Blocks\MyAccountBlock;
use WPSimpleAccessControl\ReservedArea\Blocks\RegistrationFormBlock;
use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;
use WPSimpleAccessControl\ReservedArea\Config\ConfigSanitizer;
use WPSimpleAccessControl\ReservedArea\Content\ItemDisplay;
use WPSimpleAccessControl\ReservedArea\Content\ItemMeta;
use WPSimpleAccessControl\ReservedArea\Content\ItemPresenter;
use WPSimpleAccessControl\ReservedArea\Content\PostTypeRegistrar;
use WPSimpleAccessControl\ReservedArea\Download\AttachmentGuard;
use WPSimpleAccessControl\ReservedArea\Download\DownloadEndpoint;
use WPSimpleAccessControl\ReservedArea\Download\FileStreamer;
use WPSimpleAccessControl\ReservedArea\Download\ProtectedStorage;
use WPSimpleAccessControl\ReservedArea\Download\UploadTypes;
use WPSimpleAccessControl\ReservedArea\Download\ZipBuilder;
use WPSimpleAccessControl\ReservedArea\I18n\WpmlIntegration;
use WPSimpleAccessControl\ReservedArea\Mail\Notifier;
use WPSimpleAccessControl\ReservedArea\Registration\RegistrationHandler;
use WPSimpleAccessControl\ReservedArea\Registration\RegistrationRateLimiter;
use WPSimpleAccessControl\ReservedArea\Registration\SpamGuard;
use WPSimpleAccessControl\ReservedArea\Users\AdminLockout;
use WPSimpleAccessControl\ReservedArea\Users\ProfileFields;
use WPSimpleAccessControl\ReservedArea\Users\RoleManager;
use WPSimpleAccessControl\ReservedArea\Users\UsersListScreen;
use WPSimpleAccessControl\ReservedArea\Visibility\IndexingGuard;
use WPSimpleAccessControl\ReservedArea\Visibility\TypeDefaultRules;
use WPSimpleAccessControl\Security\IpResolver;
use WPSimpleAccessControl\Support\Settings;

/**
 * Punto d'ingresso del modulo opzionale: registra i suoi servizi nel container.
 *
 * Viene chiamato da Plugin::boot() solo se l'impostazione `reserved_area_enabled` è attiva:
 * da spento il modulo non registra CPT, ruoli, blocchi né hook (fa eccezione il controllo
 * dello stato degli utenti al login, che Plugin registra sempre).
 */
final class Module {

	/**
	 * Registra i servizi del modulo e i loro hook.
	 *
	 * @param Container $container Container del plugin.
	 * @return void
	 */
	public static function register( Container $container ): void {
		// Configurazione.
		$container->set( ConfigRepository::class, static fn(): ConfigRepository => new ConfigRepository() );
		$container->set( ConfigSanitizer::class, static fn(): ConfigSanitizer => new ConfigSanitizer() );
		$container->set(
			ConfigRestController::class,
			static fn( Container $c ): ConfigRestController => new ConfigRestController(
				$c->get( ConfigRepository::class ),
				$c->get( ConfigSanitizer::class ),
				$c->get( RoleManager::class )
			)
		);
		$container->set( ReservedAreaMenu::class, static fn(): ReservedAreaMenu => new ReservedAreaMenu() );

		// Tipi di contenuto: CPT, visibilità predefinita ed esclusione da sitemap e feed.
		$container->set( PostTypeRegistrar::class, static fn( Container $c ): PostTypeRegistrar => new PostTypeRegistrar( $c->get( ConfigRepository::class ) ) );
		$container->set(
			TypeDefaultRules::class,
			static fn( Container $c ): TypeDefaultRules => new TypeDefaultRules(
				$c->get( ConfigRepository::class ),
				$c->get( AccessRuleRepository::class ),
				$c->get( AccessPolicy::class )
			)
		);
		$container->set( IndexingGuard::class, static fn( Container $c ): IndexingGuard => new IndexingGuard( $c->get( ConfigRepository::class ), $c->get( ContentAccess::class ) ) );

		// Tipologie utente: ruoli, approvazione, elenco utenti, profilo, blocco di wp-admin.
		$container->set( RoleManager::class, static fn( Container $c ): RoleManager => new RoleManager( $c->get( ConfigRepository::class ), $c->get( AccessLogger::class ), $c->get( RuleSynchronizer::class ) ) );
		$container->set( UsersListScreen::class, static fn( Container $c ): UsersListScreen => new UsersListScreen( $c->get( ConfigRepository::class ), $c->get( RoleManager::class ) ) );
		$container->set( ProfileFields::class, static fn( Container $c ): ProfileFields => new ProfileFields( $c->get( ConfigRepository::class ), $c->get( RoleManager::class ) ) );
		$container->set( AdminLockout::class, static fn( Container $c ): AdminLockout => new AdminLockout( $c->get( RoleManager::class ) ) );

		// File e download protetti.
		$container->set( ItemMeta::class, static fn( Container $c ): ItemMeta => new ItemMeta( $c->get( ConfigRepository::class ) ) );
		$container->set( ProtectedStorage::class, static fn( Container $c ): ProtectedStorage => new ProtectedStorage( $c->get( ConfigRepository::class ) ) );
		$container->set( UploadTypes::class, static fn( Container $c ): UploadTypes => new UploadTypes( $c->get( ConfigRepository::class ) ) );
		$container->set( FileStreamer::class, static fn(): FileStreamer => new FileStreamer() );
		$container->set( ZipBuilder::class, static fn(): ZipBuilder => new ZipBuilder() );
		$container->set(
			DownloadEndpoint::class,
			static fn( Container $c ): DownloadEndpoint => new DownloadEndpoint(
				$c->get( ConfigRepository::class ),
				$c->get( ContentAccess::class ),
				$c->get( AccessLogger::class ),
				$c->get( FileStreamer::class ),
				$c->get( ZipBuilder::class )
			)
		);
		$container->set( AttachmentGuard::class, static fn( Container $c ): AttachmentGuard => new AttachmentGuard( $c->get( DownloadEndpoint::class ) ) );

		// Registrazione, email e blocchi.
		$container->set( SpamGuard::class, static fn(): SpamGuard => new SpamGuard() );
		$container->set( RegistrationRateLimiter::class, static fn( Container $c ): RegistrationRateLimiter => new RegistrationRateLimiter( $c->get( Settings::class ), $c->get( IpResolver::class ) ) );
		$container->set(
			RegistrationHandler::class,
			static fn( Container $c ): RegistrationHandler => new RegistrationHandler(
				$c->get( ConfigRepository::class ),
				$c->get( SpamGuard::class ),
				$c->get( RegistrationRateLimiter::class ),
				$c->get( AccessLogger::class )
			)
		);
		$container->set( Notifier::class, static fn( Container $c ): Notifier => new Notifier( $c->get( ConfigRepository::class ) ) );
		$container->set(
			RegistrationFormBlock::class,
			static fn( Container $c ): RegistrationFormBlock => new RegistrationFormBlock(
				$c->get( ConfigRepository::class ),
				$c->get( SpamGuard::class ),
				$c->get( RegistrationHandler::class )
			)
		);
		$container->set( LoginFormBlock::class, static fn( Container $c ): LoginFormBlock => new LoginFormBlock( $c->get( LoginRenderer::class ) ) );
		$container->set( ItemPresenter::class, static fn( Container $c ): ItemPresenter => new ItemPresenter( $c->get( ConfigRepository::class ), $c->get( DownloadEndpoint::class ) ) );
		$container->set( ItemDisplay::class, static fn( Container $c ): ItemDisplay => new ItemDisplay( $c->get( ConfigRepository::class ), $c->get( ItemPresenter::class ) ) );
		$container->set(
			ContentGridBlock::class,
			static fn( Container $c ): ContentGridBlock => new ContentGridBlock(
				$c->get( ConfigRepository::class ),
				$c->get( ContentAccess::class ),
				$c->get( ItemPresenter::class ),
				$c->get( LoginRenderer::class )
			)
		);
		$container->set(
			DashboardBlock::class,
			static fn( Container $c ): DashboardBlock => new DashboardBlock(
				$c->get( ConfigRepository::class ),
				$c->get( ContentAccess::class ),
				$c->get( RoleManager::class ),
				$c->get( LoginRenderer::class )
			)
		);
		$container->set( AccountHandler::class, static fn( Container $c ): AccountHandler => new AccountHandler( $c->get( RoleManager::class ) ) );
		$container->set( MyAccountBlock::class, static fn( Container $c ): MyAccountBlock => new MyAccountBlock( $c->get( RoleManager::class ), $c->get( LoginRenderer::class ) ) );
		$container->set(
			BlockRegistrar::class,
			static fn( Container $c ): BlockRegistrar => new BlockRegistrar(
				$c->get( ConfigRepository::class ),
				$c->get( CacheHeaders::class ),
				array(
					// I renderer si creano solo quando un blocco viene davvero disegnato.
					'registration-form' => static fn( $attributes ): string => $c->get( RegistrationFormBlock::class )->render( $attributes ),
					'login-form'        => static fn( $attributes ): string => $c->get( LoginFormBlock::class )->render( $attributes ),
					'reserved-grid'     => static fn( $attributes ): string => $c->get( ContentGridBlock::class )->render( $attributes ),
					'area-dashboard'    => static fn( $attributes ): string => $c->get( DashboardBlock::class )->render( $attributes ),
					'my-account'        => static fn( $attributes ): string => $c->get( MyAccountBlock::class )->render( $attributes ),
				)
			)
		);

		$container->get( ConfigRestController::class )->register();
		$container->get( RegistrationHandler::class )->register();
		$container->get( Notifier::class )->register();
		$container->get( BlockRegistrar::class )->register();
		$container->get( ItemDisplay::class )->register();
		$container->get( AccountHandler::class )->register();
		$container->get( PostTypeRegistrar::class )->register();
		$container->get( ItemMeta::class )->register();
		$container->get( ProtectedStorage::class )->register();
		$container->get( UploadTypes::class )->register();
		$container->get( DownloadEndpoint::class )->register();
		$container->get( AttachmentGuard::class )->register();
		$container->get( TypeDefaultRules::class )->register();
		$container->get( IndexingGuard::class )->register();
		$container->get( RoleManager::class )->register();
		$container->get( AdminLockout::class )->register();

		// Multilingua: solo con WPML attivo.
		if ( WpmlIntegration::is_active() ) {
			$container->set( WpmlIntegration::class, static fn( Container $c ): WpmlIntegration => new WpmlIntegration( $c->get( ConfigRepository::class ), $c->get( RuleSynchronizer::class ) ) );
			$container->get( WpmlIntegration::class )->register();
		}

		if ( is_admin() ) {
			$container->get( ReservedAreaMenu::class )->register();
			$container->get( UsersListScreen::class )->register();
			$container->get( ProfileFields::class )->register();
		}
	}
}
