/*!
 * SPDX-FileCopyrightText: 2024-2025 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { basename, dirname, extname, parse } from 'path';

const filename = (path: string) => basename(path, extname(path));

export {
  basename,
  dirname,
  extname,
  filename,
  parse,
};
