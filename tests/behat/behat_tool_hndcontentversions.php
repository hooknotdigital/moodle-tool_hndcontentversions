<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

use Behat\Gherkin\Node\TableNode;
use Behat\Mink\Exception\ExpectationException;
use tool_hndcontentversions\output\report_page;

/**
 * The page of the tool, for browser tests.
 *
 * @package    tool_hndcontentversions
 * @category   test
 * @copyright  2026 Rohin Grover, Hooknot Digital
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tool_hndcontentversions extends behat_base {
    /**
     * Turn the name of a page into its address.
     *
     * | Report | The list of H5P items |
     *
     * @param string $page The name of the page.
     * @return moodle_url
     */
    protected function resolve_page_url(string $page): moodle_url {
        return match (strtolower($page)) {
            'report' => report_page::get_page_url(),
            default => throw new coding_exception('There is no page with this name: ' . $page),
        };
    }

    /**
     * Open a page that Moodle must refuse, and leave it again.
     *
     * After every step Moodle looks for an error on the page and fails the step, so the browser must not stay there.
     *
     * @Then I should be refused the :page page of the H5P report
     *
     * @param string $page The name of the page.
     */
    public function i_should_be_refused(string $page): void {
        $session = $this->getSession();
        $session->visit($this->locate_path($this->resolve_page_url($page)->out_as_local_url(false)));
        $text = $session->getPage()->getText();
        $session->visit($this->locate_path('/'));
        if (!str_contains($text, get_string('accessdenied', 'admin'))) {
            throw new ExpectationException("The page \"$page\" was not refused.", $session);
        }
    }

    /**
     * A long name in the list makes the other columns narrow. Their headings may take more lines, but whole words only.
     *
     * @Then no word in the table headings of the H5P report should be broken
     */
    public function no_word_should_be_broken(): void {
        $script = <<<'JS'
            (() => {
                const broken = [];
                document.querySelectorAll('.tool-hndcontentversions-table thead th').forEach((heading) => {
                    const walker = document.createTreeWalker(heading, NodeFilter.SHOW_TEXT);
                    while (walker.nextNode()) {
                        for (const word of walker.currentNode.data.matchAll(/\S+/g)) {
                            const range = document.createRange();
                            range.setStart(walker.currentNode, word.index);
                            range.setEnd(walker.currentNode, word.index + word[0].length);
                            if (new Set([...range.getClientRects()].map((box) => Math.round(box.top))).size > 1) {
                                broken.push(word[0]);
                            }
                        }
                    }
                });
                return broken.join(', ');
            })()
            JS;
        $broken = $this->evaluate_script($script);
        if ($broken !== '') {
            throw new ExpectationException("Broken words in the headings: $broken", $this->getSession());
        }
    }

    /**
     * Press a button that starts a download, and look into the file.
     *
     * Moodle's own step does the work. It joins the fields of a GET form with http_build_query(), and Moodle sets the
     * separator of that function to "&amp;". With more than one field the server then gets wrong names, and answers with
     * the page. A browser sends "&", so the step gets the same.
     *
     * Moodle 5.0 has such a step for links only. There a link with the address of the button's form is put on the page,
     * and Moodle's step downloads from that.
     *
     * @Then the :button button of the H5P report should download a file that:
     *
     * @param string $button The text of the button.
     * @param TableNode $table What the file must hold, as in Moodle's own step.
     */
    public function button_should_download(string $button, TableNode $table): void {
        if (!method_exists('behat_download', 'following_element_should_download_a_file_that')) {
            $node = json_encode($this->find_button($button)->getXpath());
            $this->execute_script(<<<JS
                const button = document.evaluate($node, document, null, XPathResult.FIRST_ORDERED_NODE_TYPE).singleNodeValue;
                const address = new URL(button.form.action);
                address.search = new URLSearchParams(new FormData(button.form, button));
                const link = document.createElement('a');
                link.href = address.href;
                link.textContent = 'Address of the button';
                button.form.after(link);
                JS);
            $this->execute('behat_download::following_should_download_a_file_that', ['Address of the button', $table]);
            return;
        }

        $separator = ini_set('arg_separator.output', '&');
        try {
            $this->execute('behat_download::following_element_should_download_a_file_that', [$button, 'button', $table]);
        } finally {
            ini_set('arg_separator.output', $separator);
        }
    }
}
