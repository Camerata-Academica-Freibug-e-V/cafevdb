/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020, 2021, 2025 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Decode an url-encoded query string.
 *
 * @param str The query string.
 *
 *
 * @return The decoded query string.
 *
 * @see {@link https://locutus.io/php/url/urlencode/}
 */
const urlDecode = function<T extends string>(str: T) {
  return decodeURIComponent(
    str
      .replace(/%(?![\da-f]{2})/gi, function() {
        // PHP tolerates poorly formed escape sequences
        return '%25';
      })
      .replace(/\+/g, '%20'),
  );
};

/**
 * Encode a query string.
 *
 * @param str The query string.
 *
 * @return The encoded query string.
 *
 * @see {@link https://locutus.io/php/url/urlencode/}
 */
const urlEncode = function<T extends string>(str: T) {
  return encodeURIComponent(str)
    .replace(/!/g, '%21')
    .replace(/'/g, '%27')
    .replace(/\(/g, '%28')
    .replace(/\)/g, '%29')
    .replace(/\*/g, '%2A')
    .replace(/~/g, '%7E')
    .replace(/%20/g, '+');
};

export {
  urlDecode,
  urlEncode,
};
