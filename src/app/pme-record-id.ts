/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020-2022, 2025 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import camelCase from 'camelcase';
import { jq } from './jquery.ts';
import {
  classSelector as pmeClassSelector,
  sys as pmeSys,
  sysNameSelector as pmeSysNameSelector,
} from './pme-selectors.ts';

/**
 * Find the record-id for the given column
 *
 * @param $container jQuery wrapper.
 *
 * @param column Name
 *
 * @return The id value or false if not found.
 */
const pmeRecordValue = function($container: JQuery, column: string) {
  // PME_sys_rec[COLUMN]
  // PME_sys_groupby_rec[COLUMN]
  const recordNames = ['rec', 'groupby_rec'];

  column = column.replace(/[A-Z]/g, (m) => '_' + m.toLowerCase());

  let idValue = -1;
  const formSelector = pmeClassSelector('form', 'form');
  const $form = $container.is(formSelector)
    ? $container
    : $container.find(formSelector);
  for (const name of recordNames) {
    const idValueProvider = $form.find(pmeSysNameSelector('input', name + '[' + column + ']'));
    idValue = idValueProvider.length === 1 ? parseInt(idValueProvider.val() as string) : -1;
    if (idValue > 0) {
      return idValue; // just take the first one found
    }
  }
  return idValue;
};

/**
 * Find the record id inside the given selector or jQuery collection.
 *
 * @param selector TBD.
 */
const pmeRec = (selector: string|JQuery) => {
  const options = { pascalCase: false };
  const records = jq(selector).find('input[name^="' + pmeSys('rec') + '"]').serializeArray();
  const result: string|Record<string, string> = {};
  for (const rec of records) {
    const key = rec.name.match(/[^[]+\[([^\]]+)\]/);
    if (key && key.length === 2) {
      result[camelCase(key[1], options)] = rec.value;
    } else {
      return rec.value;
    }
  }
  return result;
};

export {
  pmeRec as rec,
  pmeRecordValue as recordValue,
};
