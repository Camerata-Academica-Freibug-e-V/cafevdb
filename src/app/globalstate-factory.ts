/*!
 * SPDX-FileCopyrightText: 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export type * from './globalstate.ts';
import type { GlobalState } from './globalstate.ts';

import {
  subscribe as asyncSubscribe,
  awaitEmit,
  hasSubscriptions,
  unsubscribe,
} from '@rotdrop/async-nextcloud-event-bus';
import {
  GLOBAL_STATE_INITIALIZED,
  REQUEST_GLOBAL_STATE,
} from '../event-bus-events.ts';
import { initialState } from './config.ts';
import { legacyGlobalState, setGlobalStateObject } from './globalstate.ts';

if (!legacyGlobalState.initialized) {
  Object.assign(legacyGlobalState, initialState.CAFEVDB);
}

export const globalStateInitializer = async (initFunction: (legacyGlobalState: GlobalState) => void) => {
  const oldInitialized = legacyGlobalState.initialized && legacyGlobalState.PHPMyEdit.initialized;

  initFunction(legacyGlobalState);

  if (!oldInitialized && legacyGlobalState.initialized && legacyGlobalState.PHPMyEdit.initialized) {
    if (hasSubscriptions(GLOBAL_STATE_INITIALIZED)) {
      console.debug('EMIT GLOBAL STATE INITIALIZED');
      const reactiveGlobalState = await awaitEmit(GLOBAL_STATE_INITIALIZED, legacyGlobalState);
      console.info('AFTER GLOBAL STATE INITIALIZATION', reactiveGlobalState);
      setGlobalStateObject(reactiveGlobalState);
    } else {
      console.debug('AWAIT GLOBAL STATE REQUEST');
      const requestHandler = asyncSubscribe(REQUEST_GLOBAL_STATE, () => {
        unsubscribe(REQUEST_GLOBAL_STATE, requestHandler);
        console.debug('RECEIVED GLOBAL STATE REQUEST');
        return legacyGlobalState;
      });
      const initializedHandler = asyncSubscribe(GLOBAL_STATE_INITIALIZED, (reactiveGlobalState) => {
        unsubscribe(GLOBAL_STATE_INITIALIZED, initializedHandler);
        setGlobalStateObject(reactiveGlobalState);
        return legacyGlobalState;
      });
    }
  }
};
