/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { translate as t } from '@nextcloud/l10n';
import { appName } from '../../config.ts';
import { Dialog } from './custom-dialog.ts';

export interface DialogAlertArgs {
  title: string;
  text: string;
  allowHtml?: boolean;
}

const dialogAlert = async ({ title, text, allowHtml }: DialogAlertArgs) => {
  const dialog = new Dialog({
    name: title,
    text: allowHtml === true ? '' : text,
    html: allowHtml === true ? text : undefined,
    severity: 'info',
    buttons: [{
      label: t(appName, 'close'),
      variant: 'primary',
      callback() {},
    }],
  });
  return dialog.show();
};

export default dialogAlert;
