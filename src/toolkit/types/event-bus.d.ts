/*!
 * SPDX-FileCopyrightText: 2024, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// import type { Event } from '@nextcloud/event-bus';

import type { IFolder, INode, IView } from '@nextcloud/files';
import type { components as NotificationComponents } from '../../../build/ts-types/notification-api.d.ts';

/**
 * Define the type used by the notifications app as Event. These are
 * just the properties for Notification.vue from the notifications
 * app.
 */
export type Notification = NotificationComponents['schemas']['Notification'];

export interface NotificationEvent /* extends Event */ {
  notification: Notification;
}

/** See NavigationManager */
export interface INavigationEntry {
  /** Navigation id */
  id: string;
  /** If this is the currently active app */
  active: boolean;
  /** Order where this entry should be shown */
  order: number;
  /** Target of the navigation entry */
  href: string;
  /** The icon used for the naviation entry */
  icon: string;
  /** CSS color of the action indicator, only used by entries of type 'action' */
  color?: string;
  /** Type of the navigation entry ('link' vs 'settings' vs 'action') */
  type: 'link' | 'settings' | 'action';
  /** Localized name of the navigation entry */
  name: string;
  /** Whether this is the default app */
  default?: boolean;
  /** App that registered this navigation entry (not necessarly the same as the id) */
  app?: string;
  /** If this app has unread notification */
  unread: number;
  /** True when the link should be opened in a new tab */
  target?: boolean;
}

declare module '@nextcloud/event-bus' {
  interface NextcloudEvents {
    'core:navigation:action': INavigationEntry;
    'files:list:updated': {
      folder: IFolder;
      contents: INode[];
      view: IView;
    };
    'files:node:created': INode;
    'files:node:deleted': INode;
    'files:node:renamed': INode;
    'files:node:updated': INode;
    'files:sidebar:closed': undefined;
    'files:sidebar:opened': INode;
    'notifications:notification:received': NotificationEvent;
    'toggle-navigation': { open: boolean };
  }
}

export {};
