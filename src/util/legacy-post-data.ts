/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TemplatePostData } from '@rotdrop/async-nextcloud-event-bus';
import type { NormalOption } from 'object-hash';

import objectHash from 'object-hash/index.js'; // avoid using the browserified version
import { deepCopy, walk } from 'walkjs';
import Console from './console.ts';

const COMPONENT_NAME = 'legacyPostData';

const logger = new Console(COMPONENT_NAME);

export type { TemplatePostData };

export const HASH_KEY = '__post_data_hash__';
export const FRONTEND_URL_PATH_KEY = '__frontend_url_path__';

type NormalOptionsExt = NormalOption & {
  exclude: ((key: string, value: unknown, level: number) => boolean)|undefined;
};

const EXCLUDED_KEYS = [
  '__ob__', // vue reactivity hook
];

const POST_DATA_EXCLUDED_KEYS = [
  HASH_KEY, // reserved to hold the hash value
  FRONTEND_URL_PATH_KEY, // the frontend url path
  'hash',
  '_route',
  'renderAs',
];

// Keys contained in the url-params. The code should be changed to
// look at the actual parameters. However, for simplicity we just list
// the known keys here.
const URL_PARAMS_KEYS = [
  'template',
  'projectId',
  'projectName',
  'eventsProjectId',
  'eventsProjectName',
  'addContactsProjectName',
  // app calendar parameters
  'recurrenceId',
  'object',
  'context',
];

const HASH_TOP_LEVEL_EXCLUDED_KEYS = [
  ...URL_PARAMS_KEYS,
  ...POST_DATA_EXCLUDED_KEYS,
];

const EMPTY_VALUE_KEYS = [
  'projectId',
  'projectName',
  'musicianId',
  'eventsProjectId',
  'eventsProjectName',
  'addContactsProjectName',
];

/**
 * Generate a hash from the given data, excluding entries which
 * "belong to the system" or are part of the route.
 *
 * @param postData Data-record from the post-request.
 */
export const generatePostHash = (postData: TemplatePostData): string => {
  const options: NormalOptionsExt = {
    unorderedArrays: true, // sort arrays
    exclude: (key, value, level) =>
      (level === 0 && HASH_TOP_LEVEL_EXCLUDED_KEYS.includes(key))
        || EXCLUDED_KEYS.includes(key)
        || value === undefined // exclude undefined
        || value === null // or better debug the code ...
        || ('' + value) === ''
        || (EMPTY_VALUE_KEYS.includes(key) && +(value as string) === 0),
    algorithm: 'sha256',
  };
  const result = objectHash(postData, options);
  logger.debug('HASH @ OBJECT', result, postData);
  return result;
};

/**
 * Sanitize template parameters
 *
 * - remove 'template'.
 * - remove null and undefined values.
 * - remove value which evaluate to 0 for database ids.
 * - remove empty projectName.
 *
 * @param  params Template / post parameters.
 */
export const sanitizeTemplateParamsOld = (params: TemplatePostData) => Object.fromEntries(
  Object.entries(params).filter(
    ([key, value]) => key !== 'template'
      && value !== null
      && value !== undefined
      && ('' + value) !== ''
      && (!EMPTY_VALUE_KEYS.includes(key) || +(value as string) !== 0),
  ),
);

export const sanitizeTemplateParams = (params: TemplatePostData) => {
  params = deepCopy(params) as TemplatePostData;

  walk(params, {
    trackExecutedCallbacks: false,
    onVisit: {
      timing: 'postVisit',
      callback(node) {
        if (node.isRoot) {
          return;
        }
        let del = false;
        const nodeType = node.val === null ? 'value' : node.nodeType;
        switch (nodeType) {
          case 'value':
            del = node.val === null
              || node.val === undefined
              || ('' + node.val) === ''
              || (EMPTY_VALUE_KEYS.includes(node.key as string) && +(node.val as string) === 0);
            break;
          case 'array':
            del = node.val.length === 0;
            break;
          case 'object':
            del = Object.keys(node.val).length === 0;
            break;
        }
        if (del) {
          logger.debug('SANITIZE TEMPLATE PARAMS DELETING NODE', node.getPath(), '=', node.val);
          delete node.parent!.val[node.key!];
        }
      },
    },
  });

  return params;
};

/**
 * Remove empty values for projectId, projectName and musicianId,
 * remove also all null and undefined values.
 *
 * @param params Data-array from the post request.
 */
export const sanitizePostDataOld = (params: TemplatePostData): TemplatePostData => Object.fromEntries(
  Object.entries(params).filter(
    ([key, value]) => value !== null
      && value !== undefined
      && (!EMPTY_VALUE_KEYS.includes(key) || +(value as string) !== 0)
      && !POST_DATA_EXCLUDED_KEYS.includes(key)
      && !EXCLUDED_KEYS.includes(key),
  ),
) as TemplatePostData;

export const sanitizePostData = (params: TemplatePostData, excludeUrlParams = false): TemplatePostData => {
  params = deepCopy(params) as TemplatePostData;

  walk(params, {
    trackExecutedCallbacks: false,
    onVisit: {
      timing: 'postVisit',
      callback(node) {
        if (node.isRoot) {
          return;
        }
        let del = false;
        if (excludeUrlParams && node.parent?.isRoot && URL_PARAMS_KEYS.includes(node.key as string)) {
          del = true;
        } else {
          const nodeType = node.val === null ? 'value' : node.nodeType;
          switch (nodeType) {
            case 'value':
              del = node.val === null
                || node.val === undefined
                || ('' + node.val) === ''
                || (EMPTY_VALUE_KEYS.includes(node.key as string) && +(node.val as string) === 0)
                || POST_DATA_EXCLUDED_KEYS.includes(node.key as string)
                || EXCLUDED_KEYS.includes(node.key as string);
              break;
            case 'array':
              del = node.val.length === 0;
              break;
            case 'object':
              del = Object.keys(node.val).length === 0;
              break;
          }
        }
        if (del) {
          logger.debug('SANITIZE POST DATA DELETING NODE', node.getPath(), '=', node.val);
          delete node.parent!.val[node.key!];
        }
      },
    },
  });

  logger.debug('SANITIZE POST DATA RESULT', {
    excludeUrlParams,
    params: { ...params },
  });

  return params;
};
