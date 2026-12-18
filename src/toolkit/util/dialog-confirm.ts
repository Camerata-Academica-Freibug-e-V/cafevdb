/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { translate as t } from '@nextcloud/l10n';
import { Dialog } from './custom-dialog.ts';

export interface DialogConfirmArgs {
  title: string;
  text: string;
  allowHtml?: boolean;
  defaultNo?: boolean;
}

const dialogConfirm = async ({ title, text, allowHtml, defaultNo }: DialogConfirmArgs): Promise<boolean|undefined> => {
  let answer: boolean|undefined;
  const dialog = new Dialog({
    name: title,
    text: allowHtml === true ? '' : text,
    html: allowHtml === true ? text : undefined,
    severity: 'info',
    buttons: [{
      label: t('core', 'No'),
      variant: defaultNo ? 'primary' : 'secondary',
      callback() { answer = false; },
    }, {
      label: t('core', 'Yes'),
      variant: defaultNo ? 'secondary' : 'primary',
      callback() { answer = true; },
    }],
  });
  await dialog.show();
  if (answer === undefined) {
    return undefined;
  } else {
    return answer;
  }
};

export default dialogConfirm;
