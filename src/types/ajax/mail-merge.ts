/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export type { MailMergeResponse } from '../../../build/ts-types/php-modules/Controller/DTO.ts';

export const MailMergeDataset = 'dataset';
export const MailMergeDownload = 'download';
export const MailMergeCloud = 'cloud';
export type MailMergeOperation = typeof MailMergeDataset
  | typeof MailMergeDownload
  | typeof MailMergeCloud;

export interface ContactKeys {
  key: string|number;
  uri?: string;
  uid: string;
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  book: any;
}

export interface MailMergePayload {
  senderId?: number|string;
  fileName?: string;
  templateName?: string;
  projectId?: null|number;
  recipientIds?: number[];
  contactKeys?: ContactKeys[];
  addressBooksUris?: Record<string, string>;
  compositePaymentIds?: number[];
  invoiceIds?: (string|number)[];
  operation: MailMergeOperation;
  limit?: number;
  offset?: null;
}

export {};
