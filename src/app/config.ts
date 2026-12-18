/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020, 2021, 2022, 2024, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type {
  CAFEVDBInitialState,
  PMEInitialState,
} from '../../build/ts-types/php-modules/Controller/DTO.ts';

import * as ncAuth from '@nextcloud/auth';
import { getAppRootUrl, getRootUrl as getCloudRootUrl } from '@nextcloud/router';
import { appName, appPrefix } from '../config.ts';
import getInitialState from '../toolkit/util/initial-state.ts';

import { appNameTag } from 'variables.module.scss';

const initialState = {
  appName,
  CAFEVDB: {} as CAFEVDBInitialState,
  PHPMyEdit: {} as PMEInitialState,
};

try {
  const state = getInitialState<CAFEVDBInitialState>({ section: 'CAFEVDB', onError: 'throw' });
  initialState.CAFEVDB = state!;
  console.trace('CAFEVDB INITIAL STATE', initialState.CAFEVDB);
  if (appName !== initialState.CAFEVDB.appName) {
    throw new Error('appName / CAFEVDB.appName are different: ' + appName + ' / ' + initialState.CAFEVDB.appName);
  }
} catch (error) {
  console.error('Failed to load initial state for CAFEVDB', error);
}
try {
  const state = getInitialState<PMEInitialState>({ section: 'PHPMyEdit', onError: 'throw' });
  initialState.PHPMyEdit = state!;
  console.debug('PHPMyEdit INITIAL STATE', initialState.PHPMyEdit);
} catch (error) {
  console.error('Failed to load initial state for PHPMyEdit', error);
}

const cloudWebRoot = getCloudRootUrl();
const webRoot = getAppRootUrl(appName) + '/';
const cloudUser = ncAuth.getCurrentUser();

export {
  appName,
  appNameTag,
  appPrefix,
  cloudUser,
  cloudWebRoot,
  initialState,
  webRoot,
};
