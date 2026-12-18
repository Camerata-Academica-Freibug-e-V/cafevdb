/*!
 * SPDX-FileCopyrightText: 2022-2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { UrlOptions } from '@nextcloud/router';

import {
  generateOcsUrl as nextcloudGenerateOcsUrl,
  generateUrl as nextcloudGenerateUrl,
} from '@nextcloud/router';
import { appName } from '../../config.ts';

/**
 * Generate an absolute URL for this app.
 *
 * @param url The locate URL without app-prefix.
 *
 * @param urlParams Object holding url-parameters if url
 * contains parameters. "Excess" parameters will be appended as query
 * parameters to the URL.
 *
 * @param urlOptions Object with query parameters
 */
export const generateUrl = <T extends string>(
  url: T,
  urlParams?: Record<string, string|number|boolean|null>,
  urlOptions?: UrlOptions,
) => {
  // const str = '/image/{joinTable}/{ownerId}';
  url = url.replace(/^\/+/g, '') as T;
  let generated = nextcloudGenerateUrl('/apps/' + appName + '/' + url, urlParams, urlOptions);
  // remove missing parameters as optional
  generated = generated.replace(/\/%7B[^%]+%7D/g, '');
  const queryParams = { ...(urlParams || {}) };
  for (const urlParam of url.matchAll(/{([^{}]*)}/g)) {
    delete queryParams[urlParam[1]];
  }
  const queryArray: string[] = [];
  for (const [key, value] of Object.entries(queryParams)) {
    try {
      queryArray.push(key + '=' + encodeURIComponent(value?.toString() || ''));
    } catch (e) {
      console.debug('STRING CONVERSION ERROR', e);
    }
  }
  if (queryArray.length > 0) {
    generated += '?' + queryArray.join('&');
  }
  return generated;
};

export const generateOcsUrl = <T extends string>(
  url: T,
  urlParams?: Record<string, string|number|boolean|null>,
  urlOptions?: UrlOptions,
) => {
  url = url.replace(/^\/+/g, '') as T;
  let generated = nextcloudGenerateOcsUrl('/apps/' + appName + '/' + url, urlParams, urlOptions);
  // depending on the version of @nextcloud/router there are further duplicate slashes, oh well.
  generated = generated.replace(/\/\/ocs/g, '/ocs');
  const queryParams = { ...urlParams };
  for (const urlParam of url.matchAll(/{([^{}]*)}/g)) {
    delete queryParams[urlParam[1]];
  }
  const queryArray: string[] = [];
  for (const [key, value] of Object.entries(queryParams)) {
    try {
      queryArray.push(key + '=' + encodeURIComponent(value?.toString() || ''));
    } catch (e) {
      console.debug('STRING CONVERSION ERROR', e);
    }
  }
  if (queryArray.length > 0) {
    generated += '?' + queryArray.join('&');
  }
  return generated;
};

export default generateUrl;
