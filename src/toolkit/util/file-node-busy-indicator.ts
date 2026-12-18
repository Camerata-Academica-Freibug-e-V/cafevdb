/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { INode, INodeStatus } from '@nextcloud/files';

import { emit } from '@nextcloud/event-bus';
import { NodeStatus } from '@nextcloud/files';

const busyNodes: { node: INode; status?: INodeStatus }[] = [];

export const setFileNodeBusy = (node?: INode, status: boolean = true) => {
  if (node && status) {
    console.info('NODE IDS', { id: node.id });
    const busyNode = { node, status: node.status };
    node.status = NodeStatus.LOADING;
    emit('files:node:updated', node);
    busyNodes.push(busyNode);
  } else {
    for (const { node, status } of busyNodes) {
      node.status = status;
      emit('files:node:updated', node);
    }
    busyNodes.splice(0, busyNodes.length);
  }
};

export const clearFileNodeBusy = () => setFileNodeBusy(undefined, false);
