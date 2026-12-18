/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020-2022, 2025 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import backgroundJobs from './app/backgroundjobs.ts';
import onDocumentLoaded from './toolkit/util/on-document-loaded.ts';

onDocumentLoaded(
  () => backgroundJobs(),
);
