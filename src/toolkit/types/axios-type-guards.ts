/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { AxiosError, AxiosResponse } from 'axios';

import { isAxiosError } from 'axios';

export { isAxiosError } from 'axios';

// eslint-disable-next-line @typescript-eslint/no-explicit-any
export interface AxiosErrorResponse<T = unknown, D = any> extends Omit<AxiosError<T, D>, 'response'> {
  response: AxiosResponse<T, D>;
}

// eslint-disable-next-line @typescript-eslint/no-explicit-any
export const isAxiosErrorResponse = <T = unknown, D = any>(error: unknown): error is AxiosErrorResponse<T, D> =>
  isAxiosError<T, D>(error) && !!error.response;

type Messages = { messages: string[] };

// eslint-disable-next-line @typescript-eslint/no-explicit-any
export const isAxiosMessagesErrorResponse = <T extends Messages, D = any>(error: unknown): error is AxiosErrorResponse<T, D> =>
  isAxiosErrorResponse<T, D>(error) && ('messages' in error.response.data);
