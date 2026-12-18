/*!
 * SPDX-FileCopyrightText: 2022-2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ResponseType } from 'axios';

import axios from '@nextcloud/axios';
import { generateRemoteUrl, generateUrl } from '@nextcloud/router';
import { parse as parseContentDisposition } from 'content-disposition';
import fileDownload from 'js-file-download';
import { isAxiosErrorResponse } from '../types/axios-type-guards.ts';
import { generateUrl as generateAppUrl } from './generate-url.ts';

/**
 * Place a download request by posting to the given Ajax URL.
 *
 * @param url Relative download url, will be first fed in to
 * generateUrl().
 *
 * @param post Optional. Additional post-data. If present we send a
   POST request to the URL with this data.
 */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const axiosFileDownload = async (url: string, post?: Record<string, any>) => {

  const downloadUrl = (url.startsWith(generateUrl('')) || url.startsWith(generateRemoteUrl('')))
    ? url
    : generateAppUrl(url);

  const axiosOptions = { responseType: 'blob' as ResponseType };
  try {
    const response = post
      ? await axios.post(downloadUrl, post, axiosOptions)
      : await axios.get(downloadUrl, axiosOptions);

    let fileName = 'download';

    const contentDisposition = response.headers?.['content-disposition'];
    if (typeof contentDisposition === 'string') {
      const contentMeta = parseContentDisposition(contentDisposition);
      fileName = contentMeta.parameters.filename || fileName;
    }
    let contentType = response.headers?.['content-type'];
    if (typeof contentType === 'string') {
      contentType = contentType.split(';')[0];
    } else {
      contentType = 'application/octetstream';
    }
    fileDownload(response.data, fileName, contentType);
  } catch (error) {
    if (isAxiosErrorResponse(error)
      && error.response.data
      && error.response.data instanceof Blob
      && error.response.data.type === 'application/json') {
      try {
        const text = await error.response.data.text();
        const data = JSON.parse(text);
        error.response.data = data;
      } catch (error2) {
        console.error('Unable to convert JSON Blob to objecct.', { error: error2 });
      }
    }
    throw error;
  }
};

export default axiosFileDownload;
