<?php

namespace App\Domain\Content;

/** Draft copy for the first Working edition, never an authoritative public notice. */
final class LegalStarterContent
{
    /** @return array<string, string> */
    public static function bodies(): array
    {
        return [
            'legal_imprint' => <<<'HTML'
                <p>This website is operated by:</p>
                <p>[<span class="color" data-color="#b42318">Full legal name or registered business name</span>]<br>
                [<span class="color" data-color="#b42318">Street address</span>]<br>
                [<span class="color" data-color="#b42318">Postal code and city</span>]<br>
                [<span class="color" data-color="#b42318">Country</span>]</p>
                HTML,
            'legal_privacy' => <<<'HTML'
                <p>The website operator identified in the Imprint is responsible for the processing described below. For privacy enquiries, use the contact details in the Imprint.</p>
                <p><strong>Website operation.</strong> [<span class="color" data-color="#b42318">Hosting provider</span>] processes [<span class="color" data-color="#b42318">Access data collected</span>] to deliver and secure this website. Access logs are retained for [<span class="color" data-color="#b42318">Server log retention period</span>]. The legal basis is [<span class="color" data-color="#b42318">Legal basis and, where applicable, legitimate interest</span>].</p>
                <p><strong>Contact.</strong> We use the information you send us to respond to your enquiry. Contact messages are handled by [<span class="color" data-color="#b42318">Recipients or service provider categories</span>] and retained for [<span class="color" data-color="#b42318">Contact retention period or criteria</span>]. The legal basis is [<span class="color" data-color="#b42318">Legal basis and, where applicable, legitimate interest</span>].</p>
                <p><strong>Your rights.</strong> Depending on the applicable law and circumstances, you may have the right to access, correct or delete your personal data, restrict or object to its use, or receive it in a portable format. You may also have the right to complain to a data protection authority. To exercise your rights, use the contact details in the Imprint.</p>
                HTML,
            'legal_usage_rights' => <<<'HTML'
                <p>The works, images and text on this website are protected by copyright where applicable. Rights belong to the website operator or their respective rights holders. Unless a licence or applicable law permits the use, you must obtain permission from the relevant rights holder before copying, reposting, adapting, distributing or making this material available to the public.</p>
                <p>For material whose rights we control, we expressly reserve our rights in relation to text and data mining. This includes automated collection and use for training, developing or fine-tuning artificial intelligence systems. Do not use the material for those purposes without permission unless a licence or applicable law permits the use despite this reservation.</p>
                <p>For licensing enquiries, use the contact details in the Imprint.</p>
                HTML,
            'legal_disclaimer' => <<<'HTML'
                <p>This website contains links to websites operated by third parties. We do not control their content or how they handle personal data. For information about a linked website’s data practices, see its privacy notice.</p>
                HTML,
        ];
    }

    public static function hasUnresolvedPlaceholder(string $body): bool
    {
        static $placeholders;
        if ($placeholders === null) {
            $placeholders = [];
            foreach (self::bodies() as $starter) {
                foreach (self::bracketedText($starter) as $placeholder) {
                    $placeholders[$placeholder] = true;
                }
            }
        }

        foreach (self::bracketedText($body) as $candidate) {
            if (isset($placeholders[$candidate])) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function bracketedText(string $body): array
    {
        $text = RichTextDocument::plainText($body);
        preg_match_all('/\[([^\[\]]+)\]/u', $text, $matches);

        return array_map(static function (string $text): string {
            return mb_strtolower(trim(preg_replace('/[\p{Z}\s]+/u', ' ', $text) ?? $text));
        }, $matches[1]);
    }
}
