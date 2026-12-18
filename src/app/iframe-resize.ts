/*!
 * SPDX-FileCopyrightText: 2023-2025 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { loadState } from '@nextcloud/initial-state';
import { appName } from '../config.ts';
import generateAppUrl from '../toolkit/util/generate-url.ts';
import $ from './jquery.ts';

import '@iframe-resizer/jquery';

let scriptUrl: string;

interface Asset {
  hash: string;
  asset: string;
}

/**
 * Handle iframe resizing based on the size of its contents. The width
 * is prescribed by CSS, though. Perhaps we would like to resize the
 * iframe also horizontally if the screen is too small (mobile
 * devices).
 *
 * @param $iframe TBD.
 */
const iFrameResize = function($iframe: JQuery<HTMLIFrameElement>) {
  $iframe = $($iframe);

  if (!scriptUrl) {
    const iFrameContentScriptData = loadState<Asset>(appName, 'iFrameContentScript');
    scriptUrl = generateAppUrl('js/' + iFrameContentScriptData.asset + '.js');
  }

  $iframe.contents().find('head').prepend(`<script type="text/javascript" defer src="${scriptUrl}"></script>`);

  $iframe.iFrameResize({ license: 'GPLv3' });
};

export default iFrameResize;
