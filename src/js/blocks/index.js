/**
 * Entry point dei blocchi dell'area riservata.
 *
 * I blocchi sono dinamici: la definizione sta in `blocks/<nome>/block.json` (registrata
 * anche in PHP) e l'HTML lo produce il server. Qui si registra solo l'interfaccia dell'editor.
 */
import { registerBlockType } from '@wordpress/blocks';

import registrationForm from '../../../blocks/registration-form/block.json';
import loginForm from '../../../blocks/login-form/block.json';
import reservedGrid from '../../../blocks/reserved-grid/block.json';
import areaDashboard from '../../../blocks/area-dashboard/block.json';
import myAccount from '../../../blocks/my-account/block.json';
import RegistrationFormEdit from './registration-form/edit';
import LoginFormEdit from './login-form/edit';
import ReservedGridEdit from './reserved-grid/edit';
import AreaDashboardEdit from './area-dashboard/edit';
import MyAccountEdit from './my-account/edit';

[
	[ registrationForm, RegistrationFormEdit ],
	[ loginForm, LoginFormEdit ],
	[ reservedGrid, ReservedGridEdit ],
	[ areaDashboard, AreaDashboardEdit ],
	[ myAccount, MyAccountEdit ],
].forEach( ( [ metadata, edit ] ) =>
	registerBlockType( metadata, { edit, save: () => null } )
);
