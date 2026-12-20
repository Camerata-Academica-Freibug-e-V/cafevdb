/*!
 * SPDX-FileCopyrightText: 2026 Claus-Justus Heine
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { IDialogButton, IDialogSeverity } from '@nextcloud/dialogs';
import type { DefineComponent } from 'vue';

import type { DefineComponent } from 'vue';

import { spawnDialog } from '@nextcloud/vue/functions/dialog';
import CustomDialog from '../components/CustomDialog.vue';

export type CustomDialogResult = boolean | { error: unknown };

export interface CustomDialogOptions {
  name: string;
  text: string;
  /** HTML must be trusted or escaped by the caller. */
  html?: string;
  buttons: IDialogButton[];
  severity?: IDialogSeverity;
  dialogClasses?: string[];
  /** Called after mounting with this dialog's content element. */
  onReady?: (content: HTMLElement) => void;
}

type CustomDialogComponent = DefineComponent<CustomDialogOptions & {
  onClose?: (result: CustomDialogResult) => void;
}>;

export class Dialog {
  constructor(private readonly options: CustomDialogOptions) {}

  async show(): Promise<void> {
    // spawnDialog supplies its own onClose handler, which resolves the promise
    // with the dialog's close payload. The repository's *.vue shim does not
    // expose the component's props or events, so the types are asserted here.
    const result = await spawnDialog(
      CustomDialog as unknown as CustomDialogComponent,
      { ...this.options },
    ) as CustomDialogResult;
    if (typeof result === 'object' && result !== null && 'error' in result) {
      throw new Error('Custom dialog initialization failed', { cause: result.error });
    }
    if (!result) {
      throw new Error('Dialog closed');
    }
  }
}
