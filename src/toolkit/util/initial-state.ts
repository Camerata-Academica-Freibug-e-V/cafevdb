/*!
 * SPDX-FileCopyrightText: 2022, 2023, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { loadState } from '@nextcloud/initial-state';
import { appName } from '../../config.ts';

// eslint-disable-next-line @typescript-eslint/no-explicit-any
export interface GetInitialStateArgs<D = Record<string, any>> {
  section: string;
  defaults?: D|null;
  onError?: 'throw';
}

/**
 * @param args Destructuring arguments
 *
 * @param args.section The desired sub-section of initial state data.
 *
 * @param args.defaults If an object return this if the initial state
 * cannot be loaded. If undefined or null return null. If undefined
 * report an error to the browser console if the state could not be
 * found.
 *
 * @param args.onError If set to the literal 'throw' then an error is
   thrown on error. Otherwise the function return just null on error.
 */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const getInitialState = <D = Record<string, any>>({ section, defaults, onError }: GetInitialStateArgs<D> = { section: 'config' }) => {
  try {
    const result = loadState(appName, section) as D;
    return result;
  } catch (err) {
    if (defaults || defaults === null) {
      return defaults;
    }
    const message = 'Error in loadState("' + section + '")';
    if (onError === 'throw') {
      throw new Error(message, { cause: err });
    } else {
      console.error(message, err);
      return null;
    }
  }
};

export default getInitialState;
