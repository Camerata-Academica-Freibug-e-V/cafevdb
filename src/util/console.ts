/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ConsoleOptions } from '../toolkit/util/console.ts';

import { DEBUG_SMAPS } from '../debug-modes.ts';
import globalState from '../services/legacy-global-state.ts';
import ToolKitConsole from '../toolkit/util/console.ts';

class Console extends ToolKitConsole {

  constructor(prefix: string, options?: ConsoleOptions) {
    const debugSmaps = !!(globalState.debugMode & DEBUG_SMAPS);
    options = {
      smaps: { debug: debugSmaps, info: debugSmaps, warn: debugSmaps, error: debugSmaps, trace: debugSmaps, ...(options?.smaps || {}) },
      stackDepth: options?.stackDepth || 0,
    };
    super(prefix, options);
  }

}

export * from '../toolkit/util/console.ts';

export default Console;
