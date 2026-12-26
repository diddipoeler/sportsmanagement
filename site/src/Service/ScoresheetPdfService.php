<?php
/**
 * Render the bundled scoresheet form without emitting HTTP headers.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

final class ScoresheetPdfService
{
    /** Fill the fixed three-/five-part PDF forms and return their PDF bytes. */
    public static function render(object $match, array $home, array $away): string
    {
        $data = ScoresheetDataService::prepare($match, $home, $away);
        $template = JPATH_ROOT . '/media/com_sportsmanagement/scoresheet/' . $data['template'];

        if (!is_file($template) || !is_readable($template)) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 500);
        }

        if (!class_exists(ScoresheetDependencyService::class)) {
            require_once __DIR__ . '/ScoresheetDependencyService.php';
        }

        ScoresheetDependencyService::load();

        // Convert FPDM's terminal error into a generic Joomla exception
        // rather than emitting parser internals into a partial PDF response.
        $pdf = new class($template) extends \FPDM {
            /** Reject invalid PDF/form data without exposing parser internals. */
            public function Error($msg)
            {
                throw new \RuntimeException('Scoresheet PDF generation failed.', 500);
            }
        };
        $pdf->Load($data['fields'], true);
        $pdf->Merge();
        $body = $pdf->Output('S');

        if (!is_string($body) || !str_starts_with($body, '%PDF-')) {
            throw new \RuntimeException('Scoresheet PDF generation failed.', 500);
        }

        return $body;
    }
}
