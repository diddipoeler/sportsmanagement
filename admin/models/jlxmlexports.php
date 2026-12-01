<?php
/**
 *
 * SportsManagement ein Programm zur Verwaltung für Sportarten
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage models
 * @file       jlxmlexports.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Log\Log;
use Joomla\Database\ParameterType;
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportIdentifier;
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectExportService;

/**
 * sportsmanagementModelJLXMLExports
 *
 * @package
 * @author    Dieter Plöger
 * @copyright 2016
 * @version   $Id$
 * @access    public
 */
class sportsmanagementModelJLXMLExports extends BaseDatabaseModel
{
	/** @var array Last exported project snapshot for the download filename. */
	private $_project = [];

	/**
	 * Initialise the historical MVC adapter with the selected database and request context.
	 * @param array $config Joomla model configuration.
	 * @param MVCFactoryInterface|null $factory Optional MVC factory.
	 *
	 * @return void
	 */
	public function __construct($config = [], ?MVCFactoryInterface $factory = null)
	{
		parent::__construct($config, $factory);

		$database = sportsmanagementHelper::getDBConnection();
		$this->setDatabase($database);
		$this->app = Factory::getApplication();
		$this->user = $this->app->getIdentity();
		$this->jinput = $this->app->getInput();
		$this->option = $this->jinput->getCmd('option', 'com_sportsmanagement');
		$this->jsmdb = $this->getDatabase();
		$this->query = $this->jsmdb->createQuery();
	}

	/**
	 * exportData
	 *
	 * Read the selected project from the request, generate XML via the native service,
	 * stream the attachment and close the Joomla application.
	 *
	 * @access public
	 * @return null
	 * @since  1.5.0a
	 *
	 */
	public function exportData()
	{
		$projectId = $this->jinput->getInt('pid', 0);
		if ($projectId <= 0)
		{
			Log::add(Text::_('COM_SPORTSMANAGEMENT_ADMIN_XML_EXPORT_MODEL_SELECT_PROJECT'));
			return;
		}

		$output = $this->buildProjectXml($projectId, (bool) $this->jinput->getInt('update', 0));
		$this->downloadXml($output, '');
		$this->app->close();
	}

	/**
	 * Generate project XML without sending HTTP headers or closing Joomla.
	 * Reset all collected records before each build to prevent stale data
	 * from a previous project entering the new document.
	 * @param int $projectId Positive project identifier.
	 * @param bool $updateOnly Whether to export only match updates.
	 * @return string Complete historical JLG XML document.
	 * @throws \RuntimeException When the project or required references are invalid.
	 */
	protected function buildProjectXml(int $projectId, bool $updateOnly = false): string
	{
		$service = new XmlProjectExportService($this->jsmdb, (string) $this->app->get('sitename', ''));
		$this->_project = [];
		$output = $service->buildProjectXml($projectId, $updateOnly);
		$this->_project = $service->projectRecords();

		return $output;
	}

	/**
	 * downloadXml
	 *
	 * Send the generated XML as an attachment using safe headers and filename.
	 * @param mixed $data Generated XML document.
	 * @param mixed $table Optional collection name.
	 * @return void
	 * @since 1.5.0a
	 *
	 */
	public function downloadXml($data, $table)
	{
		$filename = $this->buildExportDownloadFilename((string) $table);

		header('Content-Type: text/xml; charset=utf-8');
		header('Content-Disposition: attachment; filename="' . $filename . '"');
		header('Expires: 0');
		header('Cache-Control: no-cache, no-store, must-revalidate');
		header('Pragma: no-cache');

		if (ob_get_level() > 0 && (ob_get_status()['flags'] & PHP_OUTPUT_HANDLER_CLEANABLE))
		{
			ob_clean();
		}
		echo (string) $data;
	}

	/**
	 * Build a safe filename from the already loaded project or the selected
	 * database when the historical download method is called independently.
	 * @param string $table Optional export collection name.
	 * @return string Sanitised timestamped attachment name.
	 */
	private function buildExportDownloadFilename(string $table): string
	{
		$name = 'sportsmanagement-export';
		$projectId = XmlImportIdentifier::positiveId($this->jinput->getInt('pid', 0));
		if (!$projectId)
		{
			$option = $this->jinput->getCmd('option', 'com_sportsmanagement');
			$projectId = XmlImportIdentifier::positiveId($this->app->getUserState($option . 'project'));
		}
		if ($projectId && XmlImportIdentifier::positiveId($this->_project[0]['id'] ?? null) === $projectId)
		{
			$name = (string) ($this->_project[0]['name'] ?? $name);
		}
		elseif ($projectId)
		{
			$query = $this->jsmdb->createQuery()
				->select($this->jsmdb->quoteName('name'))
				->from($this->jsmdb->quoteName('#__sportsmanagement_project'))
				->where($this->jsmdb->quoteName('id') . ' = :projectId')
				->bind(':projectId', $projectId, ParameterType::INTEGER);
			$this->jsmdb->setQuery($query, 0, 1);
			$name = trim((string) $this->jsmdb->loadResult()) ?: $name;
		}
		$safeName = OutputFilter::stringURLSafe($name . ($table !== '' ? '-' . $table : ''));
		$safeName = trim((string) preg_replace('/[^a-zA-Z0-9._-]/', '-', $safeName), '.-');

		return ($safeName ?: 'sportsmanagement-export') . '-' . date('ymd-His') . '.jlg';
	}

}
