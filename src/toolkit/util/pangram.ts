/*!
 * SPDX-FileCopyrightText: 2022, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { translate as t } from '@nextcloud/l10n';
import { appName } from '../../config.ts';

// TRANSLATORS: This should be a pangram in the target language, please have a look at
// TRANSLATORS: https://en.wikipedia.org/wiki/Pangram where you can
// TRANSLATORS: also find examples for some languages.
const pangram = t(appName, 'The quick brown fox jumps over the lazy dog.');

export default pangram;
