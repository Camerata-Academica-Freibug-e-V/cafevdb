/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020-2022, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { UrlOptions } from '@nextcloud/router';
import type { EnumPersonalSettingsKey } from '../../build/ts-types/php-modules/Controller.ts';

import {
  END_POINT_APP_GET,
  END_POINT_APP_SET,
} from '../../build/ts-types/php-modules/Controller/OrchestraSettingsController.ts';
import {
  BASE_PATH,
  END_POINT_GET,
  END_POINT_PERSONAL_SET,
} from '../../build/ts-types/php-modules/Controller/PersonalSettingsController.ts';
import generateAppUrl from '../toolkit/util/generate-url.ts';

/**
 * Generate an URL for the settings-controllers.
 *
 * @param url TBD.
 *
 * @param [urlParams] TBD.
 *
 * @param [urlOptions] TBD.
 */
const generateSettingsUrl = (
  url: string,
  urlParams?: Record<string, string|number|boolean|null>,
  urlOptions?: UrlOptions,
) => generateAppUrl(`${BASE_PATH}/${url}`, urlParams, urlOptions);

/**
 * Generate a setter-URL for the personal-settings-controller.
 *
 * @param url TBD.
 *
 * @param [urlParams] TBD.
 *
 * @param [urlOptions] TBD.
 */
const setPersonalUrl = (
  url: EnumPersonalSettingsKey|`${EnumPersonalSettingsKey}`,
  urlParams?: Record<string, string|number|boolean|null>,
  urlOptions?: UrlOptions,
) => generateSettingsUrl(`${END_POINT_PERSONAL_SET}/${url}`, urlParams, urlOptions);

/**
 * Generate a setter-URL for the app-settings-controller.
 *
 * @param url TBD.
 *
 * @param [urlParams] TBD.
 *
 * @param [urlOptions] TBD.
 */
const setAppUrl = (
  url: string,
  urlParams?: Record<string, string|number|boolean|null>,
  urlOptions?: UrlOptions,
) => generateSettingsUrl(`${END_POINT_APP_SET}/${url}`, urlParams, urlOptions);

/**
 * Generate a getter-URL for the settings-controllers.
 *
 * @param url TBD.
 *
 * @param [urlParams] TBD.
 *
 * @param [urlOptions] TBD.
 */
const getUrl = (
  url: string,
  urlParams?: Record<string, string|number|boolean|null>,
  urlOptions?: UrlOptions,
) => generateSettingsUrl(`${END_POINT_GET}/${url}`, urlParams, urlOptions);

/**
 * Generate a getter-URL for the settings-controllers.
 *
 * @param url TBD.
 *
 * @param [urlParams] TBD.
 *
 * @param [urlOptions] TBD.
 */
const getAppUrl = (
  url: string,
  urlParams?: Record<string, string|number|boolean|null>,
  urlOptions?: UrlOptions,
) => generateSettingsUrl(`${END_POINT_APP_GET}/${url}`, urlParams, urlOptions);

export {
  generateSettingsUrl as generateUrl,
  getAppUrl,
  getUrl,
  setAppUrl,
  setPersonalUrl,
};
