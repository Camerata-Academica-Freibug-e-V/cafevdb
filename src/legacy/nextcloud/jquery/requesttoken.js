/*!
 * SPDX-FileCopyrightText: 2019 Christoph Wurst <christoph@winzerhof-wurst.at>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getRequestToken as getToken } from '@nextcloud/auth';
import $ from 'jquery';

$(document).off('ajaxSend.nextcloud').on('ajaxSend.nextcloud', function(_elm, xhr, settings) {
  if (settings.crossDomain === false) {
    xhr.setRequestHeader('requesttoken', getToken());
    xhr.setRequestHeader('OCS-APIREQUEST', 'true');
    xhr.setRequestHeader('OCS-APIRequest', 'true');
  }
});
