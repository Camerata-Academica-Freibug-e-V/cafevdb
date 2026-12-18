/*!
 * SPDX-FileCopyrightText: 2024, 2025, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type {
  IFile,
  IFileType,
  IFolder,
  NodeData,
} from '@nextcloud/files';
import type { LegacyFileInfo } from '../../../build/ts-types/php-modules/Wrapped/OCA/RotDrop/Toolkit/DTO.ts';

import { getCurrentUser } from '@nextcloud/auth';
import { File, FileType, Folder } from '@nextcloud/files';
import { generateRemoteUrl } from '@nextcloud/router';
import { join } from 'path';

export type FileInfoDTO<NodeType extends IFileType = IFileType> = LegacyFileInfo<NodeType extends 'file' ? 'file' : 'dir'>;

/**
 * @param fileInfo File-info object.
 *
 * @param owner If undefined the current user is used.
 */
export function fileInfoToNode(fileInfo: FileInfoDTO<typeof FileType.File>, owner?: string): IFile;
export function fileInfoToNode(fileInfo: FileInfoDTO<typeof FileType.Folder>, owner?: string): IFolder;
export function fileInfoToNode(fileInfo: FileInfoDTO, owner?: string) {
  owner = owner || getCurrentUser()!.uid;
  const userFrontEndFolder = '/' + owner + '/files';
  if (fileInfo.topLevelFolder !== userFrontEndFolder) {
    throw new Error(`${fileInfo.path} is located outside of the front end user file space ${userFrontEndFolder}.`);
  }
  const nodeData: NodeData = {
    id: parseInt(fileInfo.fileid, 10),
    source: generateRemoteUrl(join('dav/files', owner, fileInfo.relativePath!)),
    root: `/files/${owner}`,
    mime: fileInfo.mime,
    mtime: new Date(fileInfo.lastmod * 1000),
    owner,
    size: fileInfo.size,
    permissions: fileInfo.permissions,
    attributes: {
      ...fileInfo,
      'has-preview': fileInfo.hasPreview,
    },
  };
  return fileInfo.type === FileType.File ? new File(nodeData) as IFile : new Folder(nodeData) as IFolder;
}
