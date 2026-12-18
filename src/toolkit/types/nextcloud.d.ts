/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import '@nextcloud/typings';

type SidebarAPI = Sidebar & {
  open: (path: string) => Promise<void>;
  close: () => void;
  setFullScreenMode: (fullScreen: boolean) => void;
  setShowTagsDefault: (showTagsDefault: boolean) => void;
  Tab: typeof Tab;
};

declare global {
  var OC: Nextcloud.v32.OC & { config: { versionstring: string } };
  // eslint-disable-next-line camelcase
  var _oc_webroot: string;
  // Private Files namespace
  var OCA: {
    Files: {
      Settings: unknown;
      Sidebar: SidebarAPI;
    };
  } & Record<string, any>; // eslint-disable-line @typescript-eslint/no-explicit-any
  // const OCA: Window.OCA;
  // {
  //    Files: {
  //      // eslint-disable-next-line @typescript-eslint/no-explicit-any
  //      [key: string]: any;
  //    };
  //  };
  var OCP: Nextcloud.v32.OCP;
}

export {};
