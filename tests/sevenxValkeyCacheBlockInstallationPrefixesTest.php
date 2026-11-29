<?php
/**
 * The key prefixes a clear of the view caches and cache-blocks covers (sevenxValkeyCacheBlock::installationPrefixes()):
 * every siteaccess of the installation, not only the one ezcache.php runs for. With InstallationHash=auto each
 * siteaccess has a prefix of its own (its database and site name), and --clear-id=content used to clear only that of
 * the siteaccess it ran for. DB-less and Valkey-less: only the static parts are tested.
 *   phpunit tests/sevenxValkeyCacheBlockInstallationPrefixesTest.php
 *
 * @license http://www.gnu.org/licenses/gpl-2.0.txt GNU General Public License v2 (or any later version)
 */

if ( !class_exists( 'sevenxValkeyCacheBlock' ) )
    require_once __DIR__ . '/../classes/sevenxvalkeycacheblock.php';

class sevenxValkeyCacheBlockInstallationPrefixesTest extends PHPUnit\Framework\TestCase
{
    const SERVER = '127.0.0.1:6379/0';

    public function testTheAutoHashIsThatOfEarlierReleases()
    {
        // the prefix of a siteaccess must stay what 1.0.2.6 computed, or every cached view is lost on the upgrade
        $this->assertSame( substr( hash( 'sha256', 'xa_alpha|Site' ), 0, 16 ), sevenxValkeyCacheBlock::installationHash( 'xa_alpha', 'Site', 'host|/root' ) );
        $this->assertSame( substr( hash( 'sha256', 'host|/root' ), 0, 16 ), sevenxValkeyCacheBlock::installationHash( '', '', 'host|/root' ) );
        $this->assertNull( sevenxValkeyCacheBlock::installationHash( ' ', '', null ), 'no database, no site name, no fallback: none' );
        $this->assertSame( 'sevenx_valkey_cache:abc:', sevenxValkeyCacheBlock::keyPrefix( 'sevenx_valkey_cache:', 'abc' ) );
        $this->assertSame( 'sevenx_valkey_cache:', sevenxValkeyCacheBlock::keyPrefix( 'sevenx_valkey_cache', '' ) );
    }

    public function testSiteaccessesWithTheirOwnSiteNameEachHaveAPrefixAndAllAreCleared()
    {
        $front = sevenxValkeyCacheBlock::keyPrefix( 'sevenx_valkey_cache', sevenxValkeyCacheBlock::installationHash( 'db', 'Front', null ) );
        $admin = sevenxValkeyCacheBlock::keyPrefix( 'sevenx_valkey_cache', sevenxValkeyCacheBlock::installationHash( 'db', 'Admin', null ) );
        $this->assertNotSame( $front, $admin, 'two site names, two prefixes: the reason a clear of one missed the other' );

        $prefixes = sevenxValkeyCacheBlock::prefixesOnServer( $admin, self::SERVER, array(
            array( 'server' => self::SERVER, 'prefix' => $admin ),
            array( 'server' => self::SERVER, 'prefix' => $front ),
            array( 'server' => self::SERVER, 'prefix' => $front ),
        ) );
        $this->assertSame( array( $admin, $front ), $prefixes, 'its own first, each once' );
    }

    public function testASharedFixedHashIsOnePrefix()
    {
        $p = sevenxValkeyCacheBlock::keyPrefix( 'sevenx_valkey_cache', 'expearth6015' );
        $this->assertSame( array( $p ), sevenxValkeyCacheBlock::prefixesOnServer( $p, self::SERVER, array(
            array( 'server' => self::SERVER, 'prefix' => $p ), array( 'server' => self::SERVER, 'prefix' => $p ) ) ) );
    }

    public function testAnotherServerOrNoPrefixIsLeftOut()
    {
        $own = 'sevenx_valkey_cache:aaaa:';
        $this->assertSame( array( $own ), sevenxValkeyCacheBlock::prefixesOnServer( $own, self::SERVER, array(
            array( 'server' => '10.0.0.9:6379/0', 'prefix' => 'sevenx_valkey_cache:bbbb:' ),
            array( 'server' => '127.0.0.1:6379/1', 'prefix' => 'sevenx_valkey_cache:cccc:' ),
            array( 'server' => self::SERVER, 'prefix' => null ),
            array( 'server' => self::SERVER, 'prefix' => '' ),
            array( 'prefix' => 'sevenx_valkey_cache:dddd:' ),
        ) ) );
    }
}
