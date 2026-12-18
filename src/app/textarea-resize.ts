/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020-2022, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { appName } from '../config.ts';
import $ from './jquery.ts';

const delay = 50000; // ms
const nameSpacedEvent = <T extends string>(eventName: T) => `${eventName}.${appName}TextAreaResize` as const;
const events = `${nameSpacedEvent('mouseup')} ${nameSpacedEvent('mousemove')}` as const;

console.debug('RESIZE EVENTS', { events });

// TriggeredEvent<HTMLElement, undefined, any, any>'

const handler = function(this: HTMLTextAreaElement, _event: JQuery.Event) {
  // eslint-disable-next-line @typescript-eslint/no-this-alias
  const textarea = this;
  const $textarea = $(textarea);
  const data = $textarea.data();
  if (data.oldWidth === undefined) {
    $textarea.data('oldWidth', textarea.style.width);
    $textarea.data('oldHeight', textarea.style.height);
  }
  if (textarea.style.width !== data.oldWidth || textarea.style.height !== data.oldHeight) {
    if (data.resizeTimeout) {
      clearTimeout(data.resizeTimeout);
    }
    $textarea.data(
      'resizeTimeout',
      setTimeout(function() {
        console.debug('TEXTAREA TRIGGER RESIZE', { $textarea, data });
        $textarea.trigger('resize');
      }, delay),
    );
    $textarea.data('oldWidth', textarea.style.width);
    $textarea.data('oldHeight', textarea.style.height);
  }
};

/**
 * Unfortunately, the textare element does not fire a resize
 * event. This function emulates one.
 *
 * @param $container jQuery or container for event
 * delegation.
 *
 * @param textareaSelector selector or jQuery
 */
const textareaResize = ($container: JQuery<HTMLElement>, textareaSelector?: string) => {
  if (typeof textareaSelector === 'undefined') {
    // Variant with one argument, argument must be textarea.
    $container.off(events).on({ [events]: handler });
  } else {
    $container.off(events, textareaSelector).on({ [events]: handler }, textareaSelector);
  }
};

export default textareaResize;
