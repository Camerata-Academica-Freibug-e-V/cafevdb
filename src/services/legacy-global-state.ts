/*!
 * SPDX-FileCopyrightText: 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { GlobalState } from '../app/globalstate.ts';
import type Console from '../util/console.ts';

import {
  subscribe as asyncSubscribe,
  awaitEmit,
  hasSubscriptions,
  unsubscribe,
} from '@rotdrop/async-nextcloud-event-bus';
import { reactive } from 'vue';
import { legacyGlobalState } from '../app/globalstate.ts';
import {
  GLOBAL_STATE_INITIALIZED,
  REQUEST_GLOBAL_STATE,
} from '../event-bus-events.ts';

export type { GlobalState };

export const globalState = reactive({ ...legacyGlobalState });
const {
  resolve: resolveGlobalStateInitialized,
  promise: globalStateInitialized,
} = Promise.withResolvers<GlobalState>();

let logger: Console;

const reactifyGlobalState = function(legacyGlobalState: GlobalState) {
  logger.debug('BEFORE REACTIFY GLOBAL STATE', globalState);
  Object.assign(globalState, legacyGlobalState);
  globalState.PHPMyEdit = { ...legacyGlobalState.PHPMyEdit };
  // reactive(globalState) this alone does not seem to work ...
  logger.debug('AFTER REACTIFY GLOBAL STATE', {
    globalState,
    expanded: { ...globalState },
  });
};

export const synchronizeGlobalState = async () => {
  logger = (await import('../logger.ts')).default;
  if (hasSubscriptions(REQUEST_GLOBAL_STATE)) {
    logger.debug('EMIT REQUEST GLOBAL STATE');
    const legacyGlobalState = await awaitEmit(REQUEST_GLOBAL_STATE);
    reactifyGlobalState(legacyGlobalState);
    logger.debug('AFTER GLOBAL STATE REACTIFY', globalState);
    await awaitEmit(GLOBAL_STATE_INITIALIZED, globalState);
    resolveGlobalStateInitialized(globalState);
  } else {
    logger.debug('WAIT FOR GLOBAL STATE INITIALIZED');
    const initializedHandler = asyncSubscribe(GLOBAL_STATE_INITIALIZED, (legacyGlobalState) => {
      unsubscribe(GLOBAL_STATE_INITIALIZED, initializedHandler);
      reactifyGlobalState(legacyGlobalState);
      logger.debug('AFTER GLOBAL STATE REACTIFY', globalState);
      resolveGlobalStateInitialized(globalState);
      return globalState;
    });
  }
  return globalStateInitialized;
};

export {
  globalStateInitialized,
  resolveGlobalStateInitialized,
};

export default globalState;
