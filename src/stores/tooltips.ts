/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { translate as t } from '@nextcloud/l10n';
import { defineStore } from 'pinia';
import {
  reactive,
  ref,
  watch,
} from 'vue';
import { appName } from '../config.ts';
import { DEBUG_TOOLTIPS } from '../debug-modes.ts';
import globalState from '../services/legacy-global-state.ts';
import Console from '../util/console.ts';
import { tooltips } from '../util/tooltips.ts';

const storeId = 'tooltips';

const logger = new Console(storeId);

export default defineStore(storeId, () => {

  const tooltipsData: Record<string, string> = reactive({});

  const failedKeys = ref<string[]>([]);
  const pendingKeys = ref<string[]>([]);
  const loading = ref(false);

  let lock = Promise.resolve(true);

  /**
   * Runs synchronously and provides empty strings for all missing
   * keys. The missing keys are watched for and loaded asynchronously.
   *
   * @param keys String keys to request.
   */
  const provideTooltips = (keys: string[]) => {

    const pending: string[] = [];
    for (const key of keys) {
      if (tooltipsData[key] === undefined) {
        tooltipsData[key] = '';
        pending.push(key);
      }
    }

    if (pending.length > 0) {
      loading.value = true;
      const { promise, resolve } = Promise.withResolvers<boolean>();
      lock = promise;
      pendingKeys.value.splice(pendingKeys.value.length, 0, ...pending);
      resolve(true);
    }
  };

  const failedTooltipMessage = (key: string) => (globalState.debugMode & DEBUG_TOOLTIPS)
    ? t(appName, 'No information available, fetching the tooltip with key "{key}" failed.', { key })
    : ''; // shut up

  watch(
    () => globalState.debugMode,
    () => {
      for (const key of failedKeys.value) {
        if (tooltipsData[key] !== undefined) {
          tooltipsData[key] = failedTooltipMessage(key);
        }
      }
    },
  );

  watch(
    () => pendingKeys,
    async () => {
      if (pendingKeys.value.length === 0) {
        loading.value = false;
        return;
      }
      const requestedTooltips = [...pendingKeys.value];
      await lock;
      pendingKeys.value = [];
      const newTooltips = await tooltips(requestedTooltips);
      for (const [key, tooltip] of Object.entries(newTooltips)) {
        if (!tooltip) {
          failedKeys.value.push(key);
          // tooltipsData[key] = failedTooltipMessage(key);
          tooltipsData[key] = failedTooltipMessage(key);
        } else {
          // tooltipsData[key] = tooltip;
          tooltipsData[key] = tooltip;
        }
      }
      logger.debug('TOOLTIPS AFTER FETCHING', { tooltips: { ...tooltipsData } });
    },
    { deep: true },
  );

  return {
    provideTooltips,
    tooltipsData,
    failedKeys,
    pendingKeys,
    loading,
  };
});
