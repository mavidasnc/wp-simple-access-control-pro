/**
 * Entry point dei blocchi dell'area riservata.
 *
 * I blocchi sono dinamici: la definizione sta in `blocks/<nome>/block.json` (registrata
 * anche in PHP) e l'HTML lo produce il server. Qui si registra solo l'interfaccia dell'editor.
 */
import { registerBlockType } from '@wordpress/blocks';

import registrationForm from '../../../blocks/registration-form/block.json';
import loginForm from '../../../blocks/login-form/block.json';
import RegistrationFormEdit from './registration-form/edit';
import LoginFormEdit from './login-form/edit';

registerBlockType( registrationForm, {
	edit: RegistrationFormEdit,
	save: () => null,
} );

registerBlockType( loginForm, {
	edit: LoginFormEdit,
	save: () => null,
} );
