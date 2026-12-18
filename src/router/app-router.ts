/*!
 * SPDX-FileCopyrightText: 2024-2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type {
  HistoryState,
  RouterHistory,
  RouterOptions,
} from 'vue-router';

import { generateUrl } from '@nextcloud/router';
import {
  createRouter,
  createWebHistory,
} from 'vue-router';
import { appName } from '../config.ts';
import Console from '../util/console.ts';
import appRoutes from './routes.ts';

const COMPONENT_NAME = 'app-router';
const logger = new Console(COMPONENT_NAME);

const base = generateUrl('/apps/' + appName);

export interface VueRouterHistoryState extends HistoryState {
  position: number;
  current: string;
  back: string|null;
  forward: string | null;
  replaced: boolean;
}

export interface VueRouterHistory extends RouterHistory {
  readonly state: VueRouterHistoryState;
}

export const history: VueRouterHistory = createWebHistory(base) as VueRouterHistory;

logger.info('ROUTER HISTORY JUST AFTER CREATION', {
  state: history.state,
});

const options: RouterOptions = {
  history,
  linkActiveClass: 'active',
  routes: appRoutes,
  scrollBehavior(to, _from, savedPosition) {
    if (savedPosition) {
      return { behavior: 'smooth', ...savedPosition };
    } else if (to.hash) {
      return {
        selector: to.hash,
        behavior: 'smooth',
      };
    }
  },
};

const router = createRouter(options);

export default router;
