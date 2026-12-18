/*!
 * SPDX-FileCopyrightText: 2024-2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { RouteRecordRaw } from 'vue-router';

import { translate as t } from '@nextcloud/l10n';
import { END_POINT_PAGE as controllerEndPoint } from '../../build/ts-types/php-modules/Controller/VueAppController.ts';
import { appName } from '../config.ts';
import addContactsToProjectsRoute from './add-contacts-to-project.ts';
import calendarRoutes from './calendar-routes.ts';

// import Console from '../util/console.ts';
// const COMPONENT_NAME = 'router';
// const logger = new Console(COMPONENT_NAME);

export type HomeRouteName = 'home';
export type LegayPageRouteName = 'legacy-page';
export type RouteNames = HomeRouteName|LegayPageRouteName;

const routes: RouteRecordRaw[] = [
  {
    path: '/',
    name: 'home',
    component: () => import('../components/StartPage.vue'),
    props: (_to) => ({
      routeTitle: t(appName, 'Home'),
    }),
  },
  {
    // use the human readable project-name and not the data base id for the URLs
    path: `/${controllerEndPoint}/:template/:projectName?`,
    component: () => import('../components/LegacyWrapperRouterReactivity.vue'),
    name: 'legacy-page',
    props: false,
    children: [
      addContactsToProjectsRoute,
      calendarRoutes,
    ],
  },
];

export default routes;
