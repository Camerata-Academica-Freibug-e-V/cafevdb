/*!
 * SPDX-FileCopyrightText: 2022, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getCanonicalLocale } from '@nextcloud/l10n';
import moment from '@nextcloud/moment';

const formatDate = (date: number|string|Date, flavour?: string) => {
  if (+date === parseInt('' + date, 10)) {
    if (+date < 315529200000) { // 1980 in milliseconds+
      date = +date * 1000;
    }
    date = new Date(date);
  }
  flavour = flavour ?? 'medium';
  switch (flavour) {
    case 'short':
    case 'medium':
    case 'long':
      return moment(date).format('L');
    case 'omit-year': {
      const event = new Date(date);
      const options = { month: 'short', day: 'numeric' } as const;
      return event.toLocaleString(getCanonicalLocale(), options);
    }
  }
  return moment(date).format(flavour);
};

export default formatDate;
