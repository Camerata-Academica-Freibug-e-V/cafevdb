/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ILogEntry as NextcloudLogEntry } from '@nextcloud/app-logreader/src/interfaces/ILogEntry.ts';
import type { AxiosError } from 'axios';
import type Keyable from '../keyable.d.ts';

import { isAxiosError } from '../../toolkit/types/axios-type-guards.ts';

export type { ILogEntry as NextcloudLogEntry } from '@nextcloud/app-logreader/src/interfaces/ILogEntry.ts';

export const isNextcloudLogEntry = (data: unknown): data is NextcloudLogEntry =>
  (!!data
   && typeof data === 'object'
   && !!(data as Keyable).app
   && !!(data as Keyable).level
   && !!(data as Keyable).message
   && !!(data as Keyable).reqId);

export const isNextcloudExceptionResponse = <D = unknown>(error: unknown): error is AxiosError<NextcloudLogEntry, D> =>
  isAxiosError(error) && !!error.response && isNextcloudLogEntry(error.response.data);
