/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError, showInfo, TOAST_DEFAULT_TIMEOUT /* , TOAST_PERMANENT_TIMEOUT */ } from '@nextcloud/dialogs';

export const showErrorToast = (message: string, timeout?: number, isHTML?: boolean) =>
  showError(message, { timeout: timeout || TOAST_DEFAULT_TIMEOUT, isHTML });

export const showInfoToast = (message: string, timeout: number, isHTML: boolean) =>
  showInfo(message, { timeout: timeout || TOAST_DEFAULT_TIMEOUT, isHTML });
