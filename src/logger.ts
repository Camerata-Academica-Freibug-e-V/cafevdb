/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ConsoleMethod } from './util/console.ts';

import { watch } from 'vue';
import { DEBUG_SMAPS } from './debug-modes.ts';
import globalState from './services/legacy-global-state.ts';
import Console, { defaultConsoleOptions } from './util/console.ts';

const COMPONENT = 'CAFEVDB';
const logger = new Console(COMPONENT);

watch(() => globalState.debugMode, (value) => {
  const enableSmaps = !!(value & DEBUG_SMAPS);
  for (const method of Object.keys(defaultConsoleOptions.smaps) as ConsoleMethod[]) {
    logger.enableSourceMaps(method, enableSmaps);
  }
});

export default logger;
