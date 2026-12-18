/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type {
  IException as NextcloudException,
  ILogEntry as NextcloudLogEntry,
} from '@nextcloud/app-logreader/src/interfaces/ILogEntry.ts';
import type { AxiosErrorResponse } from '../../toolkit/types/axios-type-guards.ts';
import type Keyable from '../../types/keyable.d.ts';

import { isAxiosErrorResponse } from '../../toolkit/types/axios-type-guards.ts';

export interface NextcloudExceptionLogEntry extends Omit<NextcloudLogEntry, 'exception'> {
  exception: NextcloudException;
}

export const isNextcloudLogEntry = (data: unknown): data is NextcloudLogEntry =>
  !!data && typeof data === 'object' && !!(data as Keyable).reqId && !!(data as Keyable).app;

export const isNextcloudExceptionLogEntry = (data: unknown): data is NextcloudExceptionLogEntry =>
  isNextcloudLogEntry(data) && !!data.exception;

export const isNextcloudExceptionResponse = (data: unknown): data is AxiosErrorResponse<NextcloudExceptionLogEntry> =>
  isAxiosErrorResponse(data) && isNextcloudExceptionLogEntry(data.response.data);
