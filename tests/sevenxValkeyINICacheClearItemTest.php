<?php
//
// Sevenx Valkey Cache extension for Exponential
// Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved. (https://se7enx.com)
// GNU General Public License v2.0 (or any later version)
//
// sevenxValkeyINICacheClearItem, the cache item "Valkey INI cache" (site.ini [Cache_valkey_ini]): clears the INI
// arrays in Valkey once on a kernel without eZCache::clearValkeyINICache(), never on one with it (the kernel clears
// them itself), never when the INI cache is off, and survives a connection that fails. The settings register it with
// the ini tag. No kernel and no Valkey server: stand-ins for the INI cache.
//   phpunit tests/sevenxValkeyINICacheClearItemTest.php
//

require_once __DIR__ . '/../classes/sevenxvalkeyinicacheclearitem.php';

/** The two methods the cache item calls on the INI cache */
class sevenxValkeyINICacheClearItemTestCache
{
    public $enabled = true;
    public $clears = 0;
    public $fail = false;
    public function isEnabled() { return $this->enabled; }
    public function clear()
    {
        if ( $this->fail )
            throw new RuntimeException( 'connection lost' );
        $this->clears++;
        return true;
    }
}

class sevenxValkeyINICacheClearItemTest extends PHPUnit\Framework\TestCase
{
    public function testClearsOnceOnAKernelWithoutTheHook()
    {
        $cache = new sevenxValkeyINICacheClearItemTestCache();
        $this->assertTrue( sevenxValkeyINICacheClearItem::clearCache( array( 'id' => 'valkey_ini' ), $cache, false ) );
        $this->assertSame( 1, $cache->clears );
    }

    public function testNeverClearsWhenTheKernelHasTheHook()
    {
        $cache = new sevenxValkeyINICacheClearItemTestCache();
        // nothing to do is no failure: kernels since #396 count a false as "Could not clear" (1.0.2.12)
        $this->assertTrue( sevenxValkeyINICacheClearItem::clearCache( array( 'id' => 'valkey_ini' ), $cache, true ) );
        $this->assertTrue( sevenxValkeyINICacheClearItem::purgeCache( array( 'id' => 'valkey_ini' ), $cache, true ) );
        $this->assertSame( 0, $cache->clears, 'the kernel clears Valkey itself; a second clear would raise the generation again' );
    }

    public function testPurgeClearsLikeClear()
    {
        $cache = new sevenxValkeyINICacheClearItemTestCache();
        $this->assertTrue( sevenxValkeyINICacheClearItem::purgeCache( array(), $cache, false ) );
        $this->assertSame( 1, $cache->clears );
    }

    public function testNothingWhenTheINICacheIsOff()
    {
        $cache = new sevenxValkeyINICacheClearItemTestCache();
        $cache->enabled = false;
        $this->assertTrue( sevenxValkeyINICacheClearItem::clearCache( array(), $cache, false ), 'off: nothing to clear, no failure' );
        $this->assertSame( 0, $cache->clears );
    }

    public function testAFailingConnectionDoesNotStopTheKernelClear()
    {
        $cache = new sevenxValkeyINICacheClearItemTestCache();
        $cache->fail = true;
        $this->assertFalse( sevenxValkeyINICacheClearItem::clearCache( array(), $cache, false ) );
    }

    public function testTheHookIsFoundByTheKernelMethod()
    {
        // Without a kernel there is no eZCache, so no hook; with one (run from an installation) the answer is the method's
        $expected = class_exists( 'eZCache' ) && method_exists( 'eZCache', 'clearValkeyINICache' );
        $this->assertSame( $expected, sevenxValkeyINICacheClearItem::kernelClearsValkeyINICache() );
    }

    /** The settings register the item with the ini tag and this class, so --clear-tag=ini reaches it */
    public function testSiteIniRegistersTheItemWithTheIniTag()
    {
        $ini = file_get_contents( __DIR__ . '/../settings/site.ini.append.php' );
        $this->assertMatchesRegularExpression( '/^\[Cache\]\n(?:(?!\[)[^\n]*\n|[A-Za-z]+\[\][^\n]*\n)*?CacheItems\[\]=valkey_ini\n/m', $ini );
        $this->assertMatchesRegularExpression( '/^\[Cache_valkey_ini\]$/m', $ini );
        $section = substr( $ini, strpos( $ini, '[Cache_valkey_ini]' ) );
        $section = substr( $section, 0, strpos( $section, "\n[", 1 ) ?: strlen( $section ) );
        $this->assertStringContainsString( "\ntags[]=ini\n", $section );
        $this->assertStringContainsString( "\nid=valkey_ini\n", $section );
        $this->assertStringContainsString( "\nclass=sevenxValkeyINICacheClearItem\n", $section );
        $this->assertStringContainsString( "\npurgeClass=sevenxValkeyINICacheClearItem\n", $section );
        // the id is not the kernel's: eZCache::fetchByID() returns the first item of an id, the kernel's own
        $this->assertStringNotContainsString( "\nid=ini\n", $section );
    }
}
