/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020-2023, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { appContainerSelector } from './globals.ts';
import $, { jq } from './jquery.ts';

/**
 * @param $dropDownContainer TBD.
 */
function markDialog($dropDownContainer: JQuery) {
  const $dialog = $dropDownContainer.closest('.ui-dialog.pme-table-dialog');
  $dialog.toggleClass('dialog-dropdown-shown', $dialog.find('.dropdown-shown').length > 0);
}

const hideActionMenu = <T extends HTMLElement>($dropDownContainer: JQuery<T>) => {
  $dropDownContainer
    .removeClass('dropdown-shown')
    .removeClass('context-menu');
  $dropDownContainer.find('.dropdown-content').removeAttr('style');
  return $dropDownContainer;
};

const enforceVisibility = <T extends HTMLElement>($element: JQuery<T>) => {
  const element = $element[0];
  const rect = element.getBoundingClientRect();
  const viewportWidth = window.innerWidth || document.documentElement.clientWidth;
  const viewportHeight = window.innerHeight || document.documentElement.clientHeight;

  const shift = { x: 0, y: 0 };
  if (rect.width > viewportWidth || rect.height > viewportHeight) {
    return;
  }
  if (rect.left < 0) {
    shift.x = -rect.left;
  }
  if (rect.top < 0) {
    shift.y = -rect.top;
  }
  if (rect.right > viewportWidth) {
    shift.x = viewportWidth - rect.right; // negative
  }
  if (rect.bottom > viewportHeight) {
    shift.y = viewportHeight - rect.bottom;
  }

  if (shift.x === 0 && shift.y === 0) {
    return;
  }
  $element.css({
    position: 'fixed',
    left: rect.left + shift.x,
    top: rect.top + shift.y,
  });
};

const installActionMenuHandlers = <T extends HTMLElement>($container: JQuery<T>) => {
  $container = $container || $(appContainerSelector);

  $container.on('click', '.dropdown-container.dropdown-no-hover', function(this: HTMLElement, event) {
    if ($(event.target).closest('li.dropdown-item.dropdown-no-close, li.dropdown-item.disabled').length > 0) {
      return; // ignore
    }
    const $this = $(this);
    $this.toggleClass('dropdown-shown');
    if ($this.hasClass('dropdown-shown')) {
      // only keep one menu open
      hideActionMenu($('.dropdown-container.dropdown-no-hover').not($this));
      const $dropdownContent = $this.find('.dropdown-content');
      enforceVisibility($dropdownContent);
    } else {
      hideActionMenu($this);
    }
    markDialog($this);
    $.fn.cafevTooltip.remove();
    if ($(event.target).is('button.action-menu-toggle')) {
      return false;
    }
  });

  // close all action menus when clicking outside
  $container.on('click', function(event) {
    const $menuContainer = $(event.target).closest('.dropdown-container.dropdown-no-hover');
    if ($menuContainer.length === 0) {
      markDialog(hideActionMenu($('.dropdown-container.dropdown-no-hover')));
    }
    $.fn.cafevTooltip.remove();
  });
};

/**
 * @param element Element or selector. If omitted all action menus are
 * closed.
 */
function closeActionMenu<T extends HTMLElement>(element?: string|T|JQuery<T>) {
  const $element = jq(element);
  const $menuContainer = $element.length > 0
    ? $element.closest('.dropdown-container.dropdown-no-hover')
    : $('.dropdown-container.dropdown-no-hover');
  markDialog(hideActionMenu($menuContainer));
  $.fn.cafevTooltip.remove();
}

export default installActionMenuHandlers;

export {
  closeActionMenu as close,
};
