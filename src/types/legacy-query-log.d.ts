/*!
 * SPDX-FileCopyrightText: 2025 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export interface LegacySqlQueryLogItem {
  query: string; // SQL code
  queryHash: string; // md5 hash of query for indexing purposes
  affectedRows: number; // integral
  duration: number; // micro seconds
  errorCode: number; // 0 on success
  errorInfo: null|string;
}
