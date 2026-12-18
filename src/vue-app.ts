/*!
 * SPDX-FileCopyrightText: 2024, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import Tooltip from '@rotdrop/nextcloud-vue-components/lib/directives/Tooltip';
import { options as floatingVueOptions } from 'floating-vue';
import { createPinia } from 'pinia';
import { createApp } from 'vue';
import CAFeVDB from './CAFeVDB.vue';
import * as Authorization from './authorization.ts';
import { appName } from './config.ts';
import { mixin as globalMixin } from './mixins/global-mixin.ts';
import router from './router/app-router.ts';
import { provideMountableComponents } from './services/mountable-components.ts';

import '@nextcloud/dialogs/style.css';
import 'core-js/actual';

floatingVueOptions.disposeTimeout = 1000;

const pinia = createPinia();

const provide = {
  appId: appName,
  ...Object.fromEntries(
    Object.entries(Authorization).filter(([key]) => key.startsWith('PERMISSION_')),
  ),
};

const app = createApp(CAFeVDB);
app.config.performance = !!(import.meta?.env?.DEV);
app.directive('tooltip', Tooltip);
app.mixin(globalMixin);
app.use(router);
app.use(pinia);
for (const [key, value] of Object.entries(provide)) {
  app.provide(key, value);
}
app.mount('#content');

provideMountableComponents(app);

export default app;
