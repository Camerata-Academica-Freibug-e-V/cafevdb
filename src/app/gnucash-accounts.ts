/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { AutocompleteGnuCashAccountsResponse, GnuCashAccountsAutocompleteData } from '../../build/ts-types/php-modules/Controller/DTO.ts';
import type { ResponseData } from '../types/ajax/response-data.d.ts';

import { END_POINT as autocompleteEndPoint } from '../../build/ts-types/php-modules/Controller/AccountingController.ts';
import generateAppUrl from '../toolkit/util/generate-url.ts';
import * as Ajax from './ajax.ts';
import $ from './jquery.ts';

type AccountsAutocompleteData = {
  [key: string|number]: GnuCashAccountsAutocompleteData;
};

const accountsAutocomplete: AccountsAutocompleteData = {};

// 'url' => '/projects/accounting/autocomplete/gnucash-accounts/{project}',

/**
 * Fetch the GnuCash accounts autocompletion data. If none is available, return null on error.
 *
 * @param projectIdentifier The project id or the project name.
 */
const getGnuCashAccountsAutcompleteData = async (projectIdentifier: string|number) => {
  if (+projectIdentifier <= 0) {
    console.trace('Non-positive project id, bailing out.', { projectIdentifier });
    return null;
  }
  const autocompleteData = accountsAutocomplete[projectIdentifier];
  if (autocompleteData) {
    return autocompleteData;
  }
  const url = generateAppUrl(`${autocompleteEndPoint}/${projectIdentifier}`);
  try {
    const data: ResponseData<AutocompleteGnuCashAccountsResponse> = await $.get(url);
    if (!Ajax.validateResponse(data, ['projectName', 'accounts'])) {
      return null;
    }
    accountsAutocomplete[data.projectName] = data.accounts;
    if (!isNaN(+projectIdentifier)) {
      const projectId = +projectIdentifier;
      accountsAutocomplete[projectId] = accountsAutocomplete[data.projectName];
    }
    return accountsAutocomplete[data.projectName];
  } catch (xhr) {
    await new Promise((resolve) => Ajax.handleError(xhr as JQuery.jqXHR, 'error', (xhr as JQuery.jqXHR).statusText, resolve));
    return null;
  }
};

export default getGnuCashAccountsAutcompleteData;
