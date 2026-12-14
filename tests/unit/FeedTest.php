<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WCK\Feed;
use WCK\Pricing;

defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ );
require_once __DIR__ . '/../../webcommerce-kit/includes/class-feed.php';
require_once __DIR__ . '/../../webcommerce-kit/includes/class-pricing.php';

final class FeedTest extends TestCase {
    private const HEADER = "sku,name,price,stock,category\n";

    public function testDemoInventory() : void {
        $rows = Feed::parse(file_get_contents(__DIR__ . '/../../demo/feeds/catalog.csv'), 'csv');
        $types = array_count_values(array_column(array_column($rows,'product'), 'type'));
        self::assertSame(['simple'=>190,'variable'=>10,'variation'=>30],$types);
        self::assertSame([''=>230],array_count_values(array_column($rows,'reason')));
    }

    public function testColumnMappingAndBom() : void {
        $text = "\xEF\xBB\xBFАртикул;Имя;Цена;Штук;Тип\nK8;Лампа;89.99;1;Свет";
        $rows = Feed::parse($text, 'csv', ['name'=>'Имя','price'=>'Цена','stock'=>'Штук','category'=>'Тип','sku'=>'Артикул']);
        self::assertSame('K8',$rows[0]['product']['sku']);
        self::assertSame('',$rows[0]['reason']);
    }

    public function testDuplicateSkuAndVariants() : void {
        $rows = Feed::parse("sku,name,price,stock,category,type,parent,option\nA,Desk,4,2,Desk,variable,,\na,Desk,4,2,Desk,simple,,\nB,Desk,4,2,Desk,variation,A,Oak\nC,Desk,4,2,Desk,variation,A,OAK", 'csv');
        self::assertSame(['','duplicate_sku','','variation_conflict'],array_column($rows,'reason'));
    }

    public function testStandardXmlAndYmlAgree() : void {
        $samples = __DIR__ . '/../../demo/feeds/sample.';
        self::assertSame(Feed::parse(file_get_contents($samples.'xml'),'xml'), Feed::parse(file_get_contents($samples.'yml'),'yml'));
    }

    public function testEscaping() : void {
        $rows = Feed::parse(self::HEADER."A2,Lamp & light,20,2,Desk & light", 'csv');
        $file = Feed::yml(array_column($rows,'product'), 'A & B', 'https://example.test/', 'RUB');
        self::assertStringContainsString('Lamp &amp; light', $file);
        self::assertSame($rows,Feed::parse($file,'yml'));
        $csv = Feed::csv(['name'],[['=SUM(7)'],['@obj'],[' -1'],['ordinary']]);
        self::assertSame("name\n'=SUM(7)\n'@obj\n\"' -1\"\nordinary\n",$csv);
    }

    public static function brokenFeeds() : iterable {
        yield 'DTD' => ['xml','<!DOCTYPE products><products/>'];
        yield 'bad encoding' => ['xml','<?xml version="1.0" encoding="UTF-16"?><products/>'];
        yield 'broken XML' => ['xml','<products><product></products>'];
        yield 'bad YML' => ['yml','<invalid/>'];
        yield 'archive' => ['xlsx',"PK\x03\x04"];
        yield 'oversize CSV' => ['csv',str_repeat('a',Feed::MAX_BYTES+1)];
        yield 'oversize XLSX' => ['xlsx',str_repeat('a',Feed::MAX_BYTES+1)];
        yield 'row count exceeded' => ['csv',self::HEADER.str_repeat("A2,Test,9,1,Office\n",1001)];
        yield 'duplicate column' => ['csv',"sku,name,name,price,stock,category\nX,A,B,1,2,Furniture"];
        yield 'mixed UTF-8' => ['csv',self::HEADER."A2,\xff,9,1,Office"];
    }

    #[DataProvider('brokenFeeds')]
    public function testRejectedBeforeQueue(string $kind,string $input) : void {
        $this->expectException(InvalidArgumentException::class);
        Feed::parse($input, $kind);
    }

    public static function badRows() : iterable {
        yield ['Sheet,=1,10,2,Lamp','invalid_text'];
        yield ['A,Book,-1,3,Office','invalid_price'];
        yield ['A,Lamp,5e3,0,Office','invalid_price'];
        yield ['A,<b>Demo</b>,99,3,Light','invalid_text'];
        yield [',Chair,10,2,Desk','missing_or_invalid_sku'];
        yield ['A,Item,100,1.2,Office','invalid_stock'];
    }

    #[DataProvider('badRows')]
    public function testRowReason(string $line,string $reason) : void {
        self::assertSame($reason,Feed::parse(self::HEADER.$line,'csv')[0]['reason']);
    }

    public function testRuleRoundingAndFixedPrice(): void {
        self::assertSame('10400',Pricing::amount('12800',['fixed'=>'10400','percent'=>0],0));
        self::assertSame('11520',Pricing::amount('12800',['fixed'=>null,'percent'=>10],0));
        self::assertSame('89.99',Pricing::amount('99.99',['fixed'=>null,'percent'=>10],2));
    }
}
