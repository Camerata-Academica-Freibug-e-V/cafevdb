/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { translate as t } from '@nextcloud/l10n';
import {
  // DEBUG_ALL,
  DEBUG_CSP,
  DEBUG_EMAILFORM,
  DEBUG_GENERAL,
  DEBUG_GEOCODING,
  DEBUG_L10N,
  // DEBUG_NONE,
  DEBUG_ORM,
  DEBUG_QUERY,
  DEBUG_REQUEST,
  DEBUG_SMAPS,
  DEBUG_TOOLTIPS,
} from '../build/ts-types/php-modules/Settings/ConfigConstants.ts';
import { appName } from './config.ts';

export {
  DEBUG_ALL,
  DEBUG_CSP,
  DEBUG_EMAILFORM,
  DEBUG_GENERAL,
  DEBUG_GEOCODING,
  DEBUG_L10N,
  DEBUG_NONE,
  DEBUG_ORM,
  DEBUG_QUERY,
  DEBUG_REQUEST,
  DEBUG_SMAPS,
  DEBUG_TOOLTIPS,
} from '../build/ts-types/php-modules/Settings/ConfigConstants.ts';

export const debugOptions = {
  [DEBUG_CSP]: t(appName, 'CSP Violations'),
  [DEBUG_EMAILFORM]: t(appName, 'Mass Email Form'),
  [DEBUG_GENERAL]: t(appName, 'General Information'),
  [DEBUG_GEOCODING]: t(appName, 'GeoCoding'),
  [DEBUG_L10N]: t(appName, 'L10N'),
  [DEBUG_ORM]: t(appName, 'ORM (disable caching)'),
  [DEBUG_QUERY]: t(appName, 'SQL Queries'),
  [DEBUG_REQUEST]: t(appName, 'HTTP Requests'),
  [DEBUG_SMAPS]: t(appName, 'Resolve JS Sourceode'),
  [DEBUG_TOOLTIPS]: t(appName, 'Missing Context Help'),
};

export default debugOptions;
