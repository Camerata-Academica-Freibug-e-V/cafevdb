/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020-2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import appSettings from './app/app-settings.js';
import beforeReady from './app/before-ready.ts';
import { documentReady as blogDocumentReady } from './app/blog.ts';
import { documentReady as configCheckDocumentReady } from './app/configcheck.ts';
import { documentReady as donationReceiptsReady } from './app/donation-receipts.ts';
import { documentReady as emailDocumentReady } from './app/email.ts';
import { documentReady as insurancesDocumentReady } from './app/insurance.ts';
import { documentReady as invoicesReady } from './app/invoices.js';
import { documentReady as musiciansDocumentReady } from './app/musicians.js';
import { documentReady as pageDocumentReady } from './app/page.ts';
import { documentReady as phpMyEditDocumentReady } from './app/pme.ts';
import { documentReady as projectInstrumentationNumbersDocumentReady } from './app/project-instrumentation-numbers.js';
import { documentReady as projectExtraDocumentReady } from './app/project-participant-fields.ts';
import { documentReady as projectParticipantsDocumentReady } from './app/project-participants.js';
import { documentReady as projectPaymentsReady } from './app/project-payments.ts';
import { documentReady as projectsDocumentReady } from './app/projects.ts';
import { documentReady as sepaBulkTransactionsDocumentReady } from './app/sepa-bulk-transactions.js';
import { documentReady as sepaDebitMandatesDocumentReady } from './app/sepa-debit-mandate.js';
import { documentReady as taxExemptionNoticesReady } from './app/tax-exemption-notices.js';
import attachWindowResizeHandler from './app/window-resize.ts';
import onDocumentLoaded from './toolkit/util/on-document-loaded.ts';

import '@nextcloud/dialogs/style.css';
import './app/jquery-extensions.ts';
import 'jquery-ui';
import 'core-js/actual';

require('app-navigation.scss');
require('navsnapper.scss');
require('variables-generator.scss');

onDocumentLoaded(() => {
  attachWindowResizeHandler();
  configCheckDocumentReady();
  blogDocumentReady();
  emailDocumentReady();
  musiciansDocumentReady();
  projectParticipantsDocumentReady();
  pageDocumentReady();
  projectsDocumentReady();
  projectExtraDocumentReady();
  projectInstrumentationNumbersDocumentReady();
  sepaBulkTransactionsDocumentReady();
  sepaDebitMandatesDocumentReady();
  insurancesDocumentReady();
  invoicesReady();
  projectPaymentsReady();
  taxExemptionNoticesReady();
  donationReceiptsReady();
  phpMyEditDocumentReady();
  appSettings();
  beforeReady();
});
