<?php
/**
 * Bounded success detail for Joomla 5/6 XML import reports.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

/** Count excess success entries without retaining their individual HTML. */
final class XmlImportSuccessReport
{
    private const DETAIL_LIMIT = 1000;
    private int $details = 0;
    private array $omitted = [];

    /**
     * Reserve a detail entry or count an omitted success under its trusted category.
     * Call before formatting HTML; warnings and errors must bypass this helper.
     * @param string $label Trusted success category.
     * @return bool Whether to render the individual success entry.
     */
    public function allowsDetail(string $label): bool
    {
        if ($this->details >= self::DETAIL_LIMIT) {
            $this->omitted[$label] = ($this->omitted[$label] ?? 0) + 1;

            return false;
        }

        ++$this->details;

        return true;
    }

    /**
     * Render escaped category totals for omitted successful records.
     * Does not clear counters so rendering is repeatable.
     * @param string $action Trusted description of the completed operation.
     * @return string HTML summary, empty when no details were omitted.
     */
    public function summary(string $action = 'prepared'): string
    {
        $message = '';

        foreach ($this->omitted as $label => $count) {
            $message .= '<span style="color:green">Additional '
                . htmlspecialchars($action . ' ' . $label, ENT_QUOTES, 'UTF-8')
                . ': </span><strong>' . $count . '</strong><br />';
        }

        return $message;
    }
}
