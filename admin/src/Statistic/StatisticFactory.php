<?php
/**
 * Native-first factory for SportsManagement statistic definitions.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Statistic;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

final class StatisticFactory
{
    private const TYPES = [
        'basic' => BasicStatistic::class,
        'complexsum' => ComplexSumStatistic::class,
        'complexsumpergame' => ComplexSumPerGameStatistic::class,
        'difference' => DifferenceStatistic::class,
        'eventpergame' => EventPerGameStatistic::class,
        'percentage' => PercentageStatistic::class,
        'pergame' => PerGameStatistic::class,
        'sumevents' => SumEventsStatistic::class,
        'sumstats' => SumStatsStatistic::class,
        'winpergame' => WinPerGameStatistic::class,
    ];

    /**
     * Create a fresh native statistic or a validated historical extension subclass.
     * Recognises built-in classes without manual legacy includes, keeps old
     * class aliases available, and allows locally installed custom definitions.
     * @param mixed $type Stored statistic class identifier.
     * @param DatabaseInterface|null $database Authorised model connection.
     * @return Statistic Fresh definition, bound to the calling model when supplied.
     */
    public static function create(mixed $type, ?DatabaseInterface $database = null): Statistic
    {
        if (!is_string($type) || preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/D', $type) !== 1) {
            throw new \UnexpectedValueException('Invalid statistic class identifier.');
        }

        if (!class_exists(Statistic::class, false)) {
            require_once __DIR__ . '/Statistic.php';
        }
        if (!class_exists('SMStatistic', false)) {
            class_alias(Statistic::class, 'SMStatistic');
        }

        $legacy = 'SMStatistic' . ucfirst($type);
        $native = self::TYPES[strtolower($type)] ?? null;
        if ($native !== null) {
            if (!class_exists($native)) {
                // For direct compatibility includes before Joomla registers the component namespace.
                require_once __DIR__ . '/' . substr($native, strrpos($native, '\\') + 1) . '.php';
            }
            if (!class_exists($legacy, false)) {
                class_alias($native, $legacy);
            }
            // Respect a historical extension which has already explicitly registered
            // a compatible override of a built-in statistic class.
            $class = $legacy;
        } else {
            if (!class_exists($legacy)) {
                $file = dirname(__DIR__, 2) . '/statistics/' . $type . '.php';
                if (is_file($file)) {
                    require_once $file;
                }
            }
            $class = $legacy;
        }

        if (!is_subclass_of($class, Statistic::class) || !(new \ReflectionClass($class))->isInstantiable()) {
            throw new \RuntimeException('SportsManagement statistic class could not be loaded.', 500);
        }

        $statistic = new $class();
        $statistic->setStatisticDatabase($database);

        return $statistic;
    }
}
