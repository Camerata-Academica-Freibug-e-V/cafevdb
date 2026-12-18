/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { generateUrl as nextcloudGenerateUrl } from '@nextcloud/router';
import md5 from 'blueimp-md5';
import globalState from '../services/legacy-global-state.ts';

/**
 * @param path Wiki path as string array.
 */
export function dokuWikiSection(path: string[]) {
  return [globalState.wikiNameSpace, ...path].join(':');
}

/**
 * @param path Wiki path as string array as colon separated string path.
 */
export function dokuWikiUrl(path: string|string[]) {
  const wikiPage = Array.isArray(path) ? dokuWikiSection(path) : path;
  return nextcloudGenerateUrl('/apps/dokuwiki/{wikiPage}', { wikiPage });
}

/**
 * @param path Wiki path as string array as colon separated string path.
 */
export function dokuWikiUrlTarget(path: string|string[]) {
  const wikiPage = Array.isArray(path) ? dokuWikiSection(path) : path;
  return md5(wikiPage);
}
