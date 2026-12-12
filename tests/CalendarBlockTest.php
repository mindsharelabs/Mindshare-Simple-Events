<?php

class CalendarBlockTest extends Mindshare_Events_TestCase {
    protected function tearDown(): void {
        unset($_GET['calendar_date']);
        parent::tearDown();
    }

    private function renderBlock(array $attrs): string {
        return render_block(array(
            'blockName'    => 'simple-events/calendar',
            'attrs'        => $attrs,
            'innerBlocks'  => array(),
            'innerHTML'    => '',
            'innerContent' => array(),
        ));
    }

    private function xpath(string $html): DOMXPath {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>');

        return new DOMXPath($dom);
    }

    private function texts(DOMXPath $xpath, string $query): array {
        $texts = array();
        foreach ($xpath->query($query) as $node) {
            $texts[] = trim($node->textContent);
        }

        return $texts;
    }

    private function eventInCategory(string $title, string $category): int {
        $event_id = $this->createEvent(array('post_title' => $title));
        $term     = term_exists($category, 'mind_event_category') ?: wp_insert_term($category, 'mind_event_category');
        wp_set_post_terms($event_id, array((int) $term['term_id']), 'mind_event_category');

        return $event_id;
    }

    public function test_the_block_is_registered_with_its_settings(): void {
        $block = WP_Block_Type_Registry::get_instance()->get_registered('simple-events/calendar');

        $this->assertNotNull($block);
        $this->assertSame(array('display', 'categories', 'event'), array_keys(array_intersect_key($block->attributes, array_flip(array('display', 'categories', 'event')))));
        $this->assertContains('mindevents-frontend', $block->view_script_handles);
        $this->assertContains('mindevents-frontend', $block->style_handles);
    }

    public function test_each_display_type_renders_its_view(): void {
        $event_id = $this->createEvent();
        $this->createOccurrence($event_id, '2040-07-20');
        $_GET['calendar_date'] = '2040-07-01';

        $this->assertStringContainsString('mindevents-calendar-day', $this->renderBlock(array('display' => 'calendar')));
        $this->assertStringContainsString('mindevents-list-card', $this->renderBlock(array('display' => 'list')));
        $this->assertStringContainsString('mindevents-mini-calendar', $this->renderBlock(array('display' => 'mini')));
    }

    public function test_the_output_carries_the_plugin_styles_scope(): void {
        $this->assertStringContainsString('mindevents-shell mindevents-shell--block', $this->renderBlock(array()));
    }

    public function test_categories_narrow_the_events_shown(): void {
        $this->createOccurrence($this->eventInCategory('Pottery Night', 'Clay'), '2040-07-20');
        $this->createOccurrence($this->eventInCategory('Welding Basics', 'Metal'), '2040-07-21');
        $clay = term_exists('Clay', 'mind_event_category');

        $html = $this->renderBlock(array('display' => 'list', 'categories' => array((int) $clay['term_id'])));

        $this->assertStringContainsString('Pottery Night', $html);
        $this->assertStringNotContainsString('Welding Basics', $html);
    }

    public function test_a_category_with_no_events_shows_nothing_rather_than_everything(): void {
        $this->createOccurrence($this->createEvent(array('post_title' => 'Pottery Night')), '2040-07-20');
        $empty = wp_insert_term('Glass', 'mind_event_category');

        $html = $this->renderBlock(array('display' => 'list', 'categories' => array((int) $empty['term_id'])));

        $this->assertStringNotContainsString('Pottery Night', $html);
        $this->assertStringContainsString('There are no upcoming events.', $html);
    }

    public function test_one_event_shows_only_its_own_dates(): void {
        $pottery = $this->createEvent(array('post_title' => 'Pottery Night'));
        $this->createOccurrence($pottery, '2040-07-20');
        $this->createOccurrence($this->createEvent(array('post_title' => 'Welding Basics')), '2040-07-21');

        $html = $this->renderBlock(array('display' => 'mini', 'event' => $pottery));

        $this->assertStringContainsString('Pottery Night', $html);
        $this->assertStringNotContainsString('Welding Basics', $html);
    }

    public function test_an_unpublished_event_renders_nothing(): void {
        $draft = $this->createEvent(array('post_status' => 'draft'));
        $this->createOccurrence($draft, '2040-07-20');

        $this->assertSame('', $this->renderBlock(array('event' => $draft)));
    }

    public function test_lists_of_all_events_show_upcoming_dates_only(): void {
        $event_id = $this->createEvent(array('post_title' => 'Pottery Night'));
        $this->createOccurrence($event_id, '2020-07-20');
        $this->createOccurrence($event_id, '2040-07-20');

        foreach (array('list', 'mini') as $display) {
            $html = $this->renderBlock(array('display' => $display));
            $this->assertStringContainsString('2040', $html, $display);
            $this->assertStringNotContainsString('2020', $html, $display);
        }
    }

    public function test_mini_calendar_days_link_to_their_event(): void {
        $event_id = $this->createEvent();
        $this->createOccurrence($event_id, '2040-07-20');

        $this->assertStringContainsString(get_permalink($event_id), $this->renderBlock(array('display' => 'mini')));
    }

    public function test_lists_show_every_date_unless_set_to_stack(): void {
        $block = WP_Block_Type_Registry::get_instance()->get_registered('simple-events/calendar');
        $this->assertSame('every', $block->attributes['recurring']['default']);

        $event_id = $this->createEvent(array('post_title' => 'Pottery Night'));
        foreach (array('2040-07-20', '2040-08-17', '2040-09-21') as $date) {
            $this->createOccurrence($event_id, $date);
        }

        $xpath = $this->xpath($this->renderBlock(array('display' => 'list')));

        $this->assertSame(3, $xpath->query("//article[contains(@class,'mindevents-list-card')]")->length);
        $this->assertSame(0, $xpath->query("//*[contains(@class,'mindevents-stack')]")->length);
    }

    public function test_a_stacked_list_shows_each_event_once_at_its_next_date(): void {
        $pottery = $this->createEvent(array('post_title' => 'Pottery Night'));
        $this->createOccurrence($pottery, '2020-06-15');
        $this->createOccurrence($pottery, '2040-08-17');
        $this->createOccurrence($pottery, '2040-07-20');
        $this->createOccurrence($pottery, '2040-09-21');
        $this->createOccurrence($this->createEvent(array('post_title' => 'Welding Basics')), '2040-07-25');

        $xpath = $this->xpath($this->renderBlock(array('display' => 'list', 'recurring' => 'stack')));

        // Pottery Night once, at its next date, ahead of Welding Basics.
        $this->assertSame(array('Pottery Night', 'Welding Basics'), $this->texts($xpath, "//h4[contains(@class,'mindevents-list-card__title')]"));
        $this->assertSame(array('July 2040'), $this->texts($xpath, "//h2[contains(@class,'mindevents-list-month')]"));
        $this->assertSame(1, $xpath->query("//div[@class='mindevents-stack']")->length);

        // Its other upcoming dates are folded under it; the past one is left out.
        $folded = array();
        foreach ($xpath->query("//li[contains(@class,'mindevents-stack__row')]/time") as $time) {
            $folded[] = $time->getAttribute('datetime');
        }
        $this->assertSame(array('2040-08-17', '2040-09-21'), $folded);
        $this->assertSame(array('3 dates'), $this->texts($xpath, "//*[contains(@class,'mindevents-stack__badge')]"));
        $this->assertSame(array('2 more dates'), $this->texts($xpath, "//*[contains(@class,'mindevents-stack__label-closed')]"));
    }

    public function test_a_stacks_button_controls_its_folded_dates(): void {
        foreach (array('Pottery Night', 'Welding Basics') as $title) {
            $event_id = $this->createEvent(array('post_title' => $title));
            $this->createOccurrence($event_id, '2040-07-20');
            $this->createOccurrence($event_id, '2040-08-17');
        }

        $xpath   = $this->xpath($this->renderBlock(array('display' => 'list', 'recurring' => 'stack')));
        $buttons = $xpath->query("//button[contains(@class,'mindevents-stack__toggle')]");
        $ids     = array();

        $this->assertSame(2, $buttons->length);
        foreach ($buttons as $button) {
            $dates = $xpath->query("//*[@id='" . $button->getAttribute('aria-controls') . "']");

            $this->assertSame('false', $button->getAttribute('aria-expanded'));
            $this->assertSame(1, $dates->length);
            $this->assertTrue($dates->item(0)->hasAttribute('hidden'));
            $ids[] = $button->getAttribute('aria-controls');
        }
        $this->assertCount(2, array_unique($ids));
    }

    public function test_a_folded_date_shows_its_location_only_where_it_differs(): void {
        $event_id = $this->createEvent(array('post_title' => 'Pottery Night'));
        update_post_meta($event_id, 'mindevents_location', 'Studio A');
        $this->createOccurrence($event_id, '2040-07-20');
        $this->createOccurrence($event_id, '2040-08-17');
        $this->createOccurrence($event_id, '2040-09-21', '19:00', '21:00', array('mindevents_location' => 'Courtyard'));

        $xpath = $this->xpath($this->renderBlock(array('display' => 'list', 'recurring' => 'stack')));

        $this->assertSame(array('Courtyard'), $this->texts($xpath, "//*[contains(@class,'mindevents-stack__location')]"));
    }

    public function test_only_lists_of_all_events_stack(): void {
        $event_id = $this->createEvent(array('post_title' => 'Pottery Night'));
        $this->createOccurrence($event_id, '2040-07-20');
        $this->createOccurrence($event_id, '2040-07-27');
        $_GET['calendar_date'] = '2040-07-01';

        $cases = array(
            'one event' => array('display' => 'list', 'event' => $event_id, 'recurring' => 'stack'),
            'calendar'  => array('display' => 'calendar', 'recurring' => 'stack'),
        );

        foreach ($cases as $case => $attrs) {
            $html = $this->renderBlock($attrs);
            $this->assertStringContainsString('Pottery Night', $html, $case);
            $this->assertStringNotContainsString('mindevents-stack', $html, $case);
        }
    }
}
