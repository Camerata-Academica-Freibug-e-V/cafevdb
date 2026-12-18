/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020-2022, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** @file just provide the globalState object */

import type { showMessage } from '@nextcloud/dialogs';
import type { EnumPersonalSettingsKey } from '../../build/ts-types/php-modules/Controller.ts';
import type { CAFEVDBInitialState } from '../../build/ts-types/php-modules/Controller/DTO.ts';
import type { PHPMyEditState } from './pme-state.ts';

type Toastify = ReturnType<typeof showMessage>;

export interface GlobalState extends CAFEVDBInitialState {
  appName: string;
  PHPMyEdit: PHPMyEditState;
  orchestra: string;
  wikiNameSpace: string;
  toolTipsEnabled: boolean;
  userPermissions: number;
  uploadMaxFileSize: number;
  [EnumPersonalSettingsKey.FINANCE_MODE]: boolean;
  [EnumPersonalSettingsKey.DEBUG_MODE]: number;
  [EnumPersonalSettingsKey.DEBUG_QUERY_SQL_FILTER]: string;
  [EnumPersonalSettingsKey.EXPERT_MODE]: boolean;
  [EnumPersonalSettingsKey.RESTORE_HISTORY]: boolean;

  currencyCode: string;
  currencySymbol: string;
  locale: string;
  cloudLanguage: string;
  serverRoot: string;

  initialized?: boolean;

  wysiwygEditor: string;

  creditsTimer?: NodeJS.Timeout;

  Notification?: { toasts: Toastify[] };

  oldWidth?: number;
  oldHeight?: number;

  nonce: null|string;

  language: string;

  windowResizeTimeout?: NodeJS.Timeout;

  sharedFolder: string;
}

export const legacyGlobalState: GlobalState = { initialized: false, PHPMyEdit: { initialized: false } } as GlobalState;

let globalStateObject: GlobalState = legacyGlobalState;

const globalState = new Proxy(legacyGlobalState, {
  get(_target, property) {
    return Reflect.get(globalStateObject, property);
  },
  set(_target, property, value) {
    return Reflect.set(globalStateObject, property, value);
  },
  has(_target, property) {
    return Reflect.has(globalStateObject, property);
  },
  ownKeys(_target) {
    return Reflect.ownKeys(globalStateObject);
  },
  getOwnPropertyDescriptor(_target, property) {
    return Reflect.getOwnPropertyDescriptor(globalStateObject, property);
  },
});

export const setGlobalStateObject = (state: GlobalState) => {
  globalStateObject = state;
  for (const key of Object.keys(legacyGlobalState.PHPMyEdit) as (keyof PHPMyEditState)[]) {
    delete legacyGlobalState.PHPMyEdit[key];
  }
  for (const key of Object.keys(legacyGlobalState) as (keyof GlobalState)[]) {
    delete legacyGlobalState[key];
  }
};

export default globalState;
