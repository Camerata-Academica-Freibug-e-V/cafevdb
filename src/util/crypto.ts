/*!
 * SPDX-FileCopyrightText: 2025 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type {
  CipherData,
  ProtectedMasterKey,
} from 'easy-web-crypto';

import * as WebCrypto from 'easy-web-crypto';

/**
 * derive a new key from passphrase and generate the master AES key
 * (you can now store this encrypted key for later use)
 *
 * @param passphrase Passphrase used to derive and protect the master key.
 */
export const generateMasterKey = (passphrase: string) =>
  WebCrypto.genEncryptedMasterKey(passphrase);

/**
 * decrypt the (stored) AES key to be able to encrypt/decrypt data
 *
 * @param passphrase Passphrase used to decrypt the master key.
 * @param encMasterKey Protected master key to decrypt.
 */
export const decryptMasterKey = (
  passphrase: string,
  encMasterKey: ProtectedMasterKey,
) => WebCrypto.decryptMasterKey(passphrase, encMasterKey);

/**
 * Encrypt data
 *
 * @param key Encryption key.
 * @param data Plain-text data to encrypt.
 */
export const encrypt = (key: CryptoKey, data: string) =>
  WebCrypto.encrypt(key, data);

/**
 * Decrypt data
 *
 * @param key Decryption key.
 * @param encrypted Cipher data to decrypt.
 */
export const decrypt = (key: CryptoKey, encrypted: CipherData) =>
  WebCrypto.decrypt(key, encrypted);
