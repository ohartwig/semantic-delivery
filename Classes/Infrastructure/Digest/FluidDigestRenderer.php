<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Infrastructure\Digest;

use Koh\SemanticDelivery\Domain\Contract\DigestRendererInterface;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestIssue;
use Koh\SemanticDelivery\Domain\Model\Digest\RenderedDigest;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;

/**
 * HTML through a Fluid template, plain text written here.
 *
 * Both parts carry Listmonk's own tags for the per-subscriber links. The
 * template receives them as variables ({listmonk.unsubscribeUrl}): written
 * literally, `{{ ... }}` would be read as Fluid inline syntax.
 *
 * With the edition's tracking on, the post links end in Listmonk's shorthand
 * `@TrackLink` and the open pixel `{{ TrackView }}` closes the body. Only the
 * post links: the footer's legal and account links stay direct. The tracked
 * href is written with a bare `&`. Listmonk takes everything before
 * `@TrackLink` as the URL it redirects to, so `&amp;` would end up in the
 * redirect's query; Listmonk escapes the rewritten link itself. The plain-text
 * part stays untracked.
 */
final readonly class FluidDigestRenderer implements DigestRendererInterface
{
    public const string DEFAULT_TEMPLATE = 'EXT:semantic_delivery/Resources/Private/Templates/Digest/Email.html';

    public const array LISTMONK_TAGS = [
        'unsubscribeUrl' => '{{ UnsubscribeURL }}',
        'messageUrl' => '{{ MessageURL }}',
        'trackView' => '{{ TrackView }}',
        'trackLink' => '@TrackLink',
    ];

    public function __construct(
        private ViewFactoryInterface $viewFactory,
    ) {}

    public function render(DigestIssue $issue, string $templatePath = ''): RenderedDigest
    {
        $view = $this->viewFactory->create(new ViewFactoryData(
            templatePathAndFilename: '' !== $templatePath ? $templatePath : self::DEFAULT_TEMPLATE,
        ));
        $view->assignMultiple([
            'issue' => $issue,
            'edition' => $issue->edition,
            'labels' => $issue->edition->labels,
            'items' => $issue->items,
            'topic' => $issue->topic,
            'week' => $issue->window->isoWeek(),
            'year' => $issue->window->isoYear(),
            'listmonk' => self::LISTMONK_TAGS,
        ]);

        return new RenderedDigest(trim($view->render()) . "\n", $this->text($issue));
    }

    private function text(DigestIssue $issue): string
    {
        $edition = $issue->edition;
        $labels = $edition->labels;
        $lines = [
            mb_strtoupper($issue->kicker),
            $labels->headline,
            '',
            $issue->intro,
            '',
        ];
        foreach ($issue->items as $index => $item) {
            $lines[] = ($index + 1) . '. ' . $item->title;
            if ('' !== $item->teaser) {
                $lines[] = '   ' . $item->teaser;
            }
            $lines[] = '   ' . $item->url;
            $lines[] = '';
        }
        $lines[] = '--';
        $lines[] = $issue->reason;
        $lines[] = $labels->unsubscribe . ': ' . self::LISTMONK_TAGS['unsubscribeUrl'];
        $lines[] = $labels->viewInBrowser . ': ' . self::LISTMONK_TAGS['messageUrl'];
        if ('' !== $edition->senderIdentity) {
            $lines[] = '';
            $lines[] = $edition->senderIdentity;
        }
        if ('' !== $edition->imprintUrl) {
            $lines[] = $labels->imprint . ': ' . $edition->imprintUrl;
        }
        if ('' !== $edition->privacyUrl) {
            $lines[] = $labels->privacy . ': ' . $edition->privacyUrl;
        }

        return implode("\n", $lines) . "\n";
    }
}
