<?php
/**
 * Modulo "area riservata".
 *
 * @package WPSimpleAccessControl
 */

declare(strict_types=1);

namespace WPSimpleAccessControl\ReservedArea;

use WPSimpleAccessControl\Infrastructure\Container;
use WPSimpleAccessControl\ReservedArea\Admin\ConfigRestController;
use WPSimpleAccessControl\ReservedArea\Admin\ReservedAreaMenu;
use WPSimpleAccessControl\ReservedArea\Config\ConfigRepository;
use WPSimpleAccessControl\ReservedArea\Config\ConfigSanitizer;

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

		$container->get( ConfigRestController::class )->register();

		if ( is_admin() ) {
			$container->get( ReservedAreaMenu::class )->register();
		}
	}
}
