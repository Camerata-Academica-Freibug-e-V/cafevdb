/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020-2022, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TemplatePostData } from '@rotdrop/async-nextcloud-event-bus';

import { emit as asyncEmit, subscribe as asyncSubscribe } from '@rotdrop/async-nextcloud-event-bus';
import { parse as qsParse } from 'qs';
import { LEGACY_PAGE_CLEANUP, LEGACY_PAGE_LOAD, LEGACY_PAGE_RELOAD } from '../event-bus-events.ts';
import pageBusyIcon from './busy-icon.ts';
import globalState from './globalstate.ts';
import $ from './jquery.ts';
import modalizer from './modalizer.ts';
import * as Notification from './notification.ts';
import * as PHPMyEdit from './pme-selectors.ts';

import './jquery-cafevdb-tooltips.ts';

const pageCleanup = () => {
  // Remove pending dialog when moving away from the page
  console.info('PAGE CLEANUP');

  $('.ui-dialog-content').dialog('close');
  $('.ui-dialog-content').dialog('destroy').remove();

  $('body').removeClass('dialog-titlebar-clicked');

  // remove left-over notifications
  Notification.hide();

  // remove left-over tool-tips
  $.fn.cafevTooltip.remove();
};

asyncSubscribe(LEGACY_PAGE_CLEANUP, pageCleanup);

asyncSubscribe(LEGACY_PAGE_RELOAD, () => {
  if (globalState.PHPMyEdit !== undefined) {
    const pmeForm = $('#content, #content-vue').find(PHPMyEdit.formSelector);
    pmeForm.each(function() {
      const reload = $(this).find(PHPMyEdit.classSelector('input', 'reload')).first();
      reload.trigger('click');
    });
  }
});

/**
 * Load a page through the history-aware AJAX page loader.
 *
 * @param post Post data.
 *
 * @param keepHistory Leave the history data as is.
 */
const loadPage = async function(post: string|TemplatePostData, keepHistory: boolean = false) {

  pageCleanup();

  let postObject: TemplatePostData;
  if (typeof post === 'string') {
    postObject = qsParse(post, { allowSparse: true });
  } else {
    postObject = post;
  }

  modalizer(true);
  pageBusyIcon(true);

  const eventData = { post: postObject, keepHistory };
  console.debug('LEGACY LOAD PAGE IN VUE MODE', eventData);
  return asyncEmit(LEGACY_PAGE_LOAD, eventData)
    .finally(() => {
      modalizer(false);
      pageBusyIcon(false);
    });
};

const documentReady = function() {

  // dialog-titlebar-clicked moves dialogs to front, the style/mobiles.scss

  const $main = $('main');

  $main.on('click', '.ui-dialog-titlebar', function() {
    $('body').toggleClass('dialog-titlebar-clicked');
    return false;
  });

  $('button.app-navigation-toggle').on('click', function() {
    $('body').removeClass('dialog-titlebar-clicked');
    $(this).cafevTooltip('hide');
  });
};

export {
  documentReady,
  loadPage,
};
