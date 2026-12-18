/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020, 2025 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * @file
 *
 * (UU)ID generation
 */

import { v4 as uuidv4 } from 'uuid';

// /**
//  * Generate some random Id. @TODO replace.
//  *
//  * @param {number} length TBD.
//  *
//  * @returns {string}
//  */
// const makeId = function(length) {
//   if (typeof length === 'undefined') {
//     length = 8;
//   }

//   let text = '';
//   const possible = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

//   for (let i = 0; i < length; i++) {
//     text += possible.charAt(Math.floor(Math.random() * possible.length));
//   }

//   return text;
// };

const generateId = function() {
  return uuidv4();
};

export default generateId;
