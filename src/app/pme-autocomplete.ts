/*!
 * SPDX-FileCopyrightText: 2025 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import $ from './jquery.ts';

const pmeAutocomplete = function($input: JQuery<HTMLInputElement>) {
  const autocompleteData: string[] = $input.data('autocomplete');
  if (autocompleteData) {
    $input
      .autocomplete({
        source: autocompleteData.map((x) => String(x)),
        minLength: 0,
        open(event, _ui) {
          const $input = $(event.target);
          const $results = $input.autocomplete('widget');
          // The following would place the list above the input
          // const top = $results.position().top;
          // const height = $results.outerHeight();
          // const inputHeight = $input.outerHeight();
          // const newTop = top - height - inputHeight;

          // $results.css('top', newTop + 'px');
          const $parent = $results.parent();
          $results.data('savedOverflow', $parent.css('overflow'));
          $parent.css('overflow', 'visible');
        },
        close(event, _ui) {
          const $input = $(event.target);
          const $results = $input.autocomplete('widget');
          const $parent = $results.parent();
          $parent.css('overflow', $results.data('savedOverflow'));
          $results.removeData('savedOverflow');
        },
        select(event, ui) {
          const $input = $(event.target);
          $input.val(ui.item.value);
          $input.trigger('blur');
        },
      })
      .on('focus, click', function() {
        const $this = $(this);
        if (!$this.autocomplete('widget').is(':visible')) {
          $this.autocomplete('search', $this.val()! as string);
        }
      });
  }
};

export default pmeAutocomplete;
