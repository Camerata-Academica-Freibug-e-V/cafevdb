/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getBuilder } from '@nextcloud/browser-storage';
import { appName } from '../config.ts';
import Console from './console.ts';

const COMPONENT_NAME = 'session-storage';
const logger = new Console(COMPONENT_NAME);
const browserStorage = getBuilder(appName).clearOnLogout().build();

export const setItem = <T>(key: string, data: T) => {
  try {
    browserStorage.setItem(key, JSON.stringify(data));
  } catch (error) {
    logger.error('Unable to store data in browser session.', { error, key, data });
  }
};

export const getItem = <T = unknown>(key: string) => {
  const data = browserStorage.getItem(key);
  if (!data) {
    return null;
  }
  try {
    return JSON.parse(data) as T;
  } catch (error) {
    logger.error('Unable to decode data.', { error, key, data });
    return null;
  }
};

export const removeItem = (key: string) => browserStorage.removeItem(key);

export const clear = () => browserStorage.clear();
