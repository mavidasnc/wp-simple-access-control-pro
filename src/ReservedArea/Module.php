<?php
/**
 * Modulo "area riservata".
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea;

use WPSimpleAccessControl\Domain\AccessPolicy;
use WPSimpleAccessControl\Infrastructure\Container;
use WPSimpleAccessControl\Infrastructure\Repository\AccessRuleRepository;
use WPSimpleAccessControl\ReservedArea\Admin\ConfigRestController;
use WPSimpleAccessControl\ReservedArea\Admin\ReservedAreaMenu;
use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;
use WPSimpleAccessControl\ReservedArea\Config\ConfigSanitizer;
use WPSimpleAccessControl\ReservedArea\Content\PostTypeRegistrar;
use WPSimpleAccessControl\ReservedArea\Visibility\IndexingGuard;
use WPSimpleAccessControl\ReservedArea\Visibility\TypeDefaultRules;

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
		$container->set( ConfigRepository::class, static fn(): ConfigRepository => new ConfigRepository() );
		$container->set( ConfigSanitizer::class, static fn(): ConfigSanitizer => new ConfigSanitizer() );
		$container->set(
			ConfigRestController::class,
			static fn( Container $c ): ConfigRestController => new ConfigRestController( $c->get( ConfigRepository::class ), $c->get( ConfigSanitizer::class ) )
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
		$container->set( IndexingGuard::class, static fn( Container $c ): IndexingGuard => new IndexingGuard( $c->get( ConfigRepository::class ) ) );

		$container->get( ConfigRestController::class )->register();
		$container->get( PostTypeRegistrar::class )->register();
		$container->get( TypeDefaultRules::class )->register();
		$container->get( IndexingGuard::class )->register();

		if ( is_admin() ) {
			$container->get( ReservedAreaMenu::class )->register();
		}
	}
}
