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

declare(strict_types=1);

namespace local_privateai\local;

/**
 * The result of a calculation: a card for the user and a short version for the model.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class calculation {
    /** @var string Text the figures come from, word for word. */
    public string $quote = '';

    /** @var string Where the text or the rule stands. */
    public string $source = '';

    /** @var string Address of the source. */
    public string $url = '';

    /** @var string What the model can do when the calculation was not possible. */
    private string $hint = '';

    /** @var bool Whether the card shows data of the user that the model must not get, and that counts as a source. */
    public bool $isowndata = false;

    /** @var bool Whether there is a result. */
    public bool $possible = true;

    /**
     * Constructor.
     *
     * @param string $tool Name of the tool.
     * @param string $title Title of the card.
     * @param string $result Result, or the reason why there is none.
     * @param string[] $rows Inputs and steps: text by label.
     */
    public function __construct(
        /** @var string Name of the tool. */
        public readonly string $tool,
        /** @var string Title of the card. */
        public readonly string $title,
        /** @var string Result, or the reason why there is none. */
        public readonly string $result,
        /** @var string[] Inputs and steps: text by label. */
        public readonly array $rows
    ) {
    }

    /**
     * A calculation without a result.
     *
     * @param string $tool Name of the tool.
     * @param string $title Title.
     * @param string $reason Reason for the user.
     * @param string $hint What the model can do about it, in English.
     * @return self
     */
    public static function impossible(string $tool, string $title, string $reason, string $hint = ''): self {
        $calculation = new self($tool, $title, $reason, []);
        $calculation->possible = false;
        $calculation->hint = $hint;
        return $calculation;
    }

    /**
     * Name the place the figures come from.
     *
     * @param string $source Name of the place.
     * @param string $quote Text, word for word.
     * @param string $url Address.
     * @return self
     */
    public function from(string $source, string $quote = '', string $url = ''): self {
        $this->source = $source;
        $this->quote = $quote;
        $this->url = $url;
        return $this;
    }

    /**
     * What the model gets.
     *
     * @return array
     */
    public function for_model(): array {
        if ($this->isowndata) {
            return ['note' => 'The user sees a card that answers this' . ($this->possible ? '' : ', or says why it is not possible')
                . '. You do not get the figures. Point to the card in one short sentence, and name no figures.'];
        }
        if (!$this->possible) {
            return ['error' => $this->result,
                'note' => trim('There is no result. Say so, and do not calculate it yourself. ' . $this->hint)];
        }
        return ['result' => $this->result, 'steps' => $this->rows, 'rule' => $this->quote,
            'note' => 'The user already sees this result. Repeat exactly these figures and do not calculate again.'];
    }

    /**
     * What the user sees: context of the template local_privateai/calculation. All values are plain text.
     *
     * @return array
     */
    public function for_user(): array {
        $rows = [];
        foreach ($this->rows as $label => $value) {
            $rows[] = ['label' => (string)$label, 'value' => (string)$value];
        }
        return ['title' => $this->title, 'result' => $this->result, 'possible' => $this->possible, 'rows' => $rows,
            'wording' => $this->quote, 'source' => $this->source, 'url' => $this->url];
    }

    /**
     * Cards of an answer, from the database or the assistant, cleaned for output.
     *
     * @param array|string|null $cards Cards, or their JSON.
     * @return array[]
     */
    public static function clean_cards(array|string|null $cards): array {
        $cards = is_array($cards) ? $cards : (json_decode((string)$cards, true) ?: []);
        $text = static fn(mixed $value): string => clean_param((string)$value, PARAM_NOTAGS);
        return array_map(static fn(array $card): array => [
            'title' => $text($card['title']),
            'result' => $text($card['result']),
            'possible' => (bool)$card['possible'],
            'rows' => array_map(static fn(array $row): array
                => ['label' => $text($row['label']), 'value' => $text($row['value'])], $card['rows']),
            'wording' => $text($card['wording']),
            'source' => $text($card['source']),
            'url' => clean_param($card['url'], PARAM_URL),
        ], $cards);
    }
}
