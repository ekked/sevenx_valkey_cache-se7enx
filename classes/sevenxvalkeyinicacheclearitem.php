<?php
//
// Sevenx Valkey Cache extension for Exponential / eZ Publish Legacy
// Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved. (https://se7enx.com)
//
// This program is free software; you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation; either version 2 of the License, or
// (at your option) any later version.
//

/*!
  \class sevenxValkeyINICacheClearItem sevenxvalkeyinicacheclearitem.php
  \brief The kernel cache item "Valkey INI cache": clears the compiled INI arrays kept in Valkey.

  Registered in this extension's site.ini.append.php ([Cache] CacheItems[]=valkey_ini, tag ini), so
  ezcache.php --clear-tag=ini, --clear-id=valkey_ini, --clear-all and Setup > Cache clear the INI arrays
  in Valkey with the kernel's INI caches on disk, on every Exponential 6.0.15 kernel.

  1.0.2.10: the 6.0.15 stable kernel cleared the INI caches on disk only (it has no eZCache::clearValkeyINICache()),
  so the arrays in Valkey stayed until they expired. Kernels that have that hook clear Valkey themselves with
  their ini and global_ini items: there this item does nothing, so a clear never raises the generation twice
  more than the kernel already does.
*/

class sevenxValkeyINICacheClearItem
{
    /** Whether the kernel clears the INI arrays in Valkey itself (eZCache::clearValkeyINICache(), newer 6.0.15 kernels) */
    public static function kernelClearsValkeyINICache()
    {
        return class_exists( 'eZCache' ) && method_exists( 'eZCache', 'clearValkeyINICache' );
    }

    /**
     * Clears this installation's compiled INI arrays in Valkey, unless the kernel does it itself.
     *
     * @param array $cacheItem the kernel's cache item (unused)
     * @param object|null $cache the INI cache (tests); null: sevenxValkeyINICache::instance()
     * @param bool|null $kernelHook whether the kernel has its own hook (tests); null: found out
     * @return bool false only when the arrays could not be cleared (Valkey gone away mid-clear). Nothing to do is no
     *              failure: when the kernel clears Valkey itself, or the INI cache in Valkey is off, this returns true.
     *              Kernels since PR #396 (2026-11-30) count an item whose clear returns false as failed, and
     *              ezcache.php --clear-tag=ini then ended with "Could not clear Valkey INI cache (valkey_ini)" on every
     *              kernel that has the hook (exponential.earth, 2026-12-08), although nothing was left in Valkey
     */
    public static function clearCache( $cacheItem = array(), $cache = null, $kernelHook = null )
    {
        if ( $kernelHook === null )
            $kernelHook = self::kernelClearsValkeyINICache();
        if ( $kernelHook )
            return true;
        if ( $cache === null )
        {
            if ( !class_exists( 'sevenxValkeyINICache' ) )
                return true;
            $cache = sevenxValkeyINICache::instance();
        }
        if ( !$cache->isEnabled() )
            return true;
        try
        {
            return (bool)$cache->clear();
        }
        catch ( Exception $e )
        {
            // Valkey gone away mid-clear: the kernel's clear goes on; the arrays expire by their TTL
            if ( class_exists( 'eZDebug' ) )
                eZDebug::writeWarning( 'Could not clear the INI arrays in Valkey: ' . $e->getMessage(), __METHOD__ );
            return false;
        }
    }

    /** --purge does the same: the arrays are dropped by raising the generation, there is nothing to purge in steps */
    public static function purgeCache( $cacheItem = array(), $cache = null, $kernelHook = null )
    {
        return self::clearCache( $cacheItem, $cache, $kernelHook );
    }
}
