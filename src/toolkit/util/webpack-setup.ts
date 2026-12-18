/*!
 * SPDX-FileCopyrightText: 2022, 2023, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getRequestToken, onRequestTokenUpdate } from '@nextcloud/auth';
import { generateFilePath } from '@nextcloud/router';
import { appName } from '../../config.ts';

declare global {
  var __webpack_public_path__: string;
  var __webpack_nonce__: string;
}

__webpack_public_path__ = generateFilePath(appName, '', '');
__webpack_nonce__ = btoa(getRequestToken() || '');

// this may not be necessary as the actual secret value does not change
onRequestTokenUpdate(function(token) {
  __webpack_nonce__ = btoa(token);
});
