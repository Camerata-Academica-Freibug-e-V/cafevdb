/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020-2022, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import Tooltip from '@rotdrop/nextcloud-vue-components/lib/directives/Tooltip';
import { createPinia } from 'pinia';
import { createApp } from 'vue';
import PersonalSettings from './components/PersonalSettings.vue';
import { appName } from './config.ts';
import { mixin as globalMixin } from './mixins/global-mixin.ts';

import '@nextcloud/dialogs/style.css';
import 'core-js/actual';

const pinia = createPinia();

const app = createApp(PersonalSettings);
app.config.performance = !!(import.meta?.env?.DEV);
app.directive('tooltip', Tooltip);
app.provide('appId', appName);
app.mixin(globalMixin);
app.use(pinia);

app.mount('#personal-settings-vue');
