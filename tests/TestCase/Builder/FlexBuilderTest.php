<?php
declare(strict_types=1);

namespace LineMessaging\Test\TestCase\Builder;

use InvalidArgumentException;
use LineMessaging\Builder\FlexBuilder;
use LogicException;
use PHPUnit\Framework\TestCase;

class FlexBuilderTest extends TestCase
{
    public function testAddingContentWithoutBubbleFailsClearly(): void
    {
        $this->expectException(LogicException::class);
        (new FlexBuilder())->addBodyText('hello');
    }

    public function testBuildReturnsBubbleForOneAndCarouselForMany(): void
    {
        $builder = new FlexBuilder();
        $builder->addBubble()->addBodyText('one');
        $this->assertSame('bubble', $builder->build()['type']);

        $builder->addBubble()->addBodyText('two');
        $carousel = $builder->build();
        $this->assertSame('carousel', $carousel['type']);
        $this->assertCount(2, $carousel['contents']);
    }

    public function testBodyTextZeroIsKeptAndEmptyStringSkipped(): void
    {
        $builder = new FlexBuilder();
        $builder->addBubble()->addBodyText('0')->addBodyText('');

        $contents = $builder->getBubble()['body']['contents'];
        $this->assertCount(1, $contents);
        $this->assertSame('0', $contents[0]['text']);
    }

    public function testNullValuesAreRemovedFromOutput(): void
    {
        $builder = new FlexBuilder();
        $builder->addBubble()->addImageToBody('https://example.com/a.png');

        $image = $builder->getBubble()['body']['contents'][0];
        $this->assertArrayNotHasKey('action', $image);
        $this->assertStringNotContainsString('null', $builder->toJson());
    }

    public function testBoxDropsEmptyEntriesAndKeepsListShape(): void
    {
        $builder = new FlexBuilder();
        $box = $builder->box([null, $builder->text('a'), [], $builder->text('b')], 'horizontal');

        $this->assertSame([0, 1], array_keys($box['contents']));
    }

    public function testConfigIsMergedRecursively(): void
    {
        $builder = new FlexBuilder(['colorSchemes' => ['custom' => ['headerColor' => '#123456']]]);
        $builder->addBubble()->addHeader([$builder->text('x')])->applyColorScheme('custom');
        $this->assertSame('#123456', $builder->getBubble()['header']['backgroundColor']);

        // built-in schemes survive
        $builder->addBubble()->addHeader([$builder->text('x')])->applyColorScheme('error');
        $this->assertSame('#842029', $builder->getBubble()['header']['backgroundColor']);
    }

    public function testColorSchemeRecolorsHeaderButKeepsExplicitBodyColors(): void
    {
        $builder = new FlexBuilder();
        $builder->addBubble()
            ->addHeader([$builder->text('Title', 'lg', '#000000')])
            ->addBodyText('default colour')
            ->addBodyText('explicit colour', 'sm', '#4f4f4f')
            ->applyColorScheme('error');

        $bubble = $builder->getBubble();
        $this->assertSame('#ffffff', $bubble['header']['contents'][0]['color']);
        $this->assertSame('#842029', $bubble['header']['backgroundColor']);
        $this->assertSame('#4f4f4f', $bubble['body']['contents'][1]['color']);
    }

    public function testColorSchemeWithoutHeaderDoesNotFail(): void
    {
        $builder = new FlexBuilder();
        $builder->addBubble()->addBodyText('x')->applyColorScheme('info');
        $this->assertArrayNotHasKey('header', $builder->getBubble());
    }

    public function testUnknownColorSchemeThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new FlexBuilder())->addBubble()->applyColorScheme('nope');
    }

    public function testAddImageToFooterCreatesFooter(): void
    {
        $builder = new FlexBuilder();
        $builder->addBubble()->addImageToFooter('https://example.com/a.png');
        $this->assertSame('image', $builder->getBubble()['footer']['contents'][0]['type']);
    }

    public function testUriButtonTruncatesLabelTo40Characters(): void
    {
        $button = (new FlexBuilder())->uriButton(str_repeat('ก', 60), 'https://example.com');
        $this->assertSame(40, mb_strlen($button['action']['label']));
    }

    public function testDeprecatedAddTextAliasStillWorks(): void
    {
        $builder = new FlexBuilder();
        $this->assertSame($builder->text('hi', 'sm', '#fff', 'bold'), $builder->addText('hi', 'sm', '#fff', 'bold'));
    }

    public function testJsonKeepsUnicode(): void
    {
        $builder = new FlexBuilder();
        $builder->addBubble()->addBodyText('ลางาน');
        $this->assertStringContainsString('ลางาน', $builder->toJson());
    }

    public function testKeyValueBuildsHorizontalRowWithAlignedTexts(): void
    {
        $row = (new FlexBuilder())->keyValue('Quantity', '10 kg');

        $this->assertSame('horizontal', $row['layout']);
        $this->assertSame('start', $row['contents'][0]['align']);
        $this->assertSame('end', $row['contents'][1]['align']);
        $this->assertSame('10 kg', $row['contents'][1]['text']);
    }

    public function testKeyValueReplacesEmptyValueWithDash(): void
    {
        $row = (new FlexBuilder())->keyValue('Remark', '');
        $this->assertSame('-', $row['contents'][1]['text']);
    }

    public function testAddKeyValuesAcceptsMapAndPairsAndSkipsNull(): void
    {
        $builder = new FlexBuilder();
        $builder->addBubble()->addKeyValues(['Qty' => '10', 'Skipped' => null, 'Total' => 250.5]);
        $builder->addKeyValues([['Item', 'A'], ['Item', 'B']]);

        $rows = $builder->getBubble()['body']['contents'];
        $this->assertCount(4, $rows);
        $this->assertSame('250.5', $rows[1]['contents'][1]['text']);
        $this->assertSame('B', $rows[3]['contents'][1]['text']);
    }

    public function testAddButtonsDefaultsToPrimaryThenSecondaryAndStacks(): void
    {
        $builder = new FlexBuilder();
        $builder->addBubble()->addButtons([
            ['label' => 'Approve', 'uri' => 'https://example.com/a'],
            ['label' => 'View', 'uri' => 'https://example.com/b'],
            ['label' => 'Ack', 'action' => ['type' => 'postback', 'label' => 'Ack', 'data' => 'x=1']],
        ]);

        $footer = $builder->getBubble()['footer'];
        $this->assertSame('sm', $footer['spacing']);
        $this->assertSame(['primary', 'secondary', 'secondary'], array_column($footer['contents'], 'style'));
        $this->assertSame('postback', $footer['contents'][2]['action']['type']);
    }

    public function testAddButtonsCanBeCalledAgainAndAcceptsReadyMadeButtons(): void
    {
        $builder = new FlexBuilder();
        $builder->addBubble()->addButtons([['label' => 'One', 'uri' => 'https://example.com/1']]);
        $builder->addButtons([$builder->uriButton('Two', 'https://example.com/2', 'link')]);

        $buttons = $builder->getBubble()['footer']['contents'];
        $this->assertCount(2, $buttons);
        $this->assertSame('primary', $buttons[0]['style']);
        $this->assertSame('link', $buttons[1]['style']);
    }

    public function testAddTitleCardStylesHeaderOnly(): void
    {
        $builder = new FlexBuilder();
        $builder->addBubble()->addTitleCard('Invoice', 'December', 'error')->addBodyText('body');

        $bubble = $builder->getBubble();
        $this->assertSame('#842029', $bubble['header']['backgroundColor']);
        $this->assertSame('#ffffff', $bubble['header']['contents'][0]['color']);
        $this->assertSame('December', $bubble['header']['contents'][1]['text']);
        $this->assertSame('#000000', $bubble['body']['contents'][0]['color']);
    }

    public function testAddTitleCardWithoutSubtitleOrSchemeUsesDefaults(): void
    {
        $builder = new FlexBuilder();
        $builder->addBubble()->addTitleCard('Plain');

        $header = $builder->getBubble()['header'];
        $this->assertCount(1, $header['contents']);
        $this->assertSame('#F2F0EC', $header['backgroundColor']);
    }

    public function testAddTitleCardRejectsUnknownScheme(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new FlexBuilder())->addBubble()->addTitleCard('x', null, 'nope');
    }

    public function testAddNoticeUsesSchemeColours(): void
    {
        $builder = new FlexBuilder();
        $builder->addBubble()->addNotice('FYI only', 'success');

        $notice = $builder->getBubble()['body']['contents'][0];
        $this->assertSame('#0f5132', $notice['backgroundColor']);
        $this->assertSame('#ffffff', $notice['contents'][0]['color']);
        $this->assertSame('FYI only', $notice['contents'][0]['text']);
    }

    public function testTableHasHeaderSeparatorAndRowsWithColumnFlex(): void
    {
        $builder = new FlexBuilder();
        $table = $builder->table(
            [['label' => 'Product', 'flex' => 5], ['label' => 'Stock', 'flex' => 2, 'align' => 'end']],
            [['Noodles', 12], ['Sauce', 3]],
        );

        // header row, separator, two data rows
        $this->assertCount(4, $table['contents']);
        $this->assertSame('separator', $table['contents'][1]['type']);
        $header = $table['contents'][0]['contents'];
        $this->assertSame('Product', $header[0]['text']);
        $this->assertSame(5, $header[0]['flex']);
        $this->assertSame('end', $header[1]['align']);

        $row = $table['contents'][2]['contents'];
        $this->assertSame('12', $row[1]['text']);
        $this->assertSame('end', $row[1]['align']);
        $this->assertSame(2, $row[1]['flex']);
    }

    public function testTableWithoutLabelsHasNoHeader(): void
    {
        $table = (new FlexBuilder())->table([['flex' => 1], ['flex' => 1]], [['a', 'b']]);
        $this->assertCount(1, $table['contents']);
    }

    public function testTableStripesEveryOtherRowWhenZebraIsOn(): void
    {
        $builder = new FlexBuilder();
        $rows = [['a'], ['b'], ['c'], ['d']];

        $striped = $builder->table([['label' => 'X']], $rows)['contents'];
        $this->assertArrayNotHasKey('backgroundColor', $striped[2]);
        $this->assertSame('#F6F6F6', $striped[3]['backgroundColor']);
        $this->assertArrayNotHasKey('backgroundColor', $striped[4]);
        $this->assertSame('#F6F6F6', $striped[5]['backgroundColor']);

        $plain = $builder->table([['label' => 'X']], $rows, false)['contents'];
        $this->assertArrayNotHasKey('backgroundColor', $plain[3]);
    }

    public function testTableCellOverridesAndEmptyCells(): void
    {
        $table = (new FlexBuilder())->table(
            [['label' => 'Item'], ['label' => 'Stock', 'align' => 'end']],
            [['Gum', ['text' => '0', 'color' => '#C0392B', 'weight' => 'bold']], ['', null]],
        );

        $first = $table['contents'][2]['contents'];
        $this->assertSame('#C0392B', $first[1]['color']);
        $this->assertSame('bold', $first[1]['weight']);

        $empty = $table['contents'][3]['contents'];
        $this->assertSame('-', $empty[0]['text']);
        $this->assertSame('-', $empty[1]['text']);
    }

    public function testShortRowsAreFilledAndAddTableAppendsToBody(): void
    {
        $builder = new FlexBuilder();
        $builder->addBubble()->addTable([['label' => 'A'], ['label' => 'B']], [['only one']], true, 'sm', 'xl');

        $table = $builder->getBubble()['body']['contents'][0];
        $this->assertSame('xl', $table['margin']);
        $this->assertSame('-', $table['contents'][2]['contents'][1]['text']);
    }
}
