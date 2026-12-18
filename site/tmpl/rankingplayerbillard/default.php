<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    1.0.05
 * @package    Sportsmanagement
 * @subpackage rankingplayerbillard
 * @file       default.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 * https://github.com/parallax/jsPDF
 */
defined('_JEXEC') or die('Restricted access');
use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

if (class_exists(SportsManagementHelper::class)) {
    SportsManagementHelper::addTemplatePaths(['globalviews'], $this);
}

echo htmlspecialchars((string) $this->project->name, ENT_QUOTES, 'UTF-8');
?>
<script src="https://unpkg.com/xlsx/dist/xlsx.full.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const table = document.getElementById('rankingplayerbillard');
    const pdf = document.getElementById('jsm-billard-pdf');
    const excel = document.getElementById('jsm-billard-excel');
    if (!table || !pdf || !excel) {
        return;
    }
    pdf.disabled = !(window.jspdf && window.jspdf.jsPDF);
    excel.disabled = !window.XLSX;
    pdf.addEventListener('click', function () {
        const doc = new window.jspdf.jsPDF('l', 'pt', 'a4');
        if (typeof doc.autoTable !== 'function') {
            return;
        }
        doc.autoTable({html: '#rankingplayerbillard'});
        doc.save('table.pdf');
    });
    excel.addEventListener('click', function () {
        const workbook = window.XLSX.utils.table_to_book(table, {sheet: 'Sheet JS'});
        window.XLSX.writeFile(workbook, 'SheetJSTableExport.xlsx');
    });
});
</script>
<button type="button" id="jsm-billard-pdf" disabled><?php echo HTMLHelper::_('image', 'media/com_sportsmanagement/jl_images/pdf.png', Text::_('COM_SPORTSMANAGEMENT_SCORESHEET_EXPORT'), ['width' => 40]); ?> PDF</button>
<button type="button" id="jsm-billard-excel" disabled><?php echo HTMLHelper::_('image', 'media/com_sportsmanagement/jl_images/excel.png', Text::_('COM_SPORTSMANAGEMENT_SCORESHEET_EXPORT'), ['width' => 40]); ?> EXCEL</button>
<div class="row table-responsive" id="customers">
<table class="table table-striped" id="rankingplayerbillard">
  
<?php
  echo '<tr>';

echo '<td>';
echo Text::_('Ranking');
echo '</td>';    
echo '<td>';
echo Text::_('Naam speler');
echo '</td>';    
  echo '<td>';
echo Text::_('Ploeg');
echo '</td>';    
  echo '<td>';
echo '';
echo '</td>';    

  
foreach ( $this->rounds as $key => $value )
  {
echo '<td colspan="2">';
echo htmlspecialchars((string) $value->roundcode, ENT_QUOTES, 'UTF-8');

echo '</td>';    
  }
  /**
echo '<td>';
echo 'Total';

echo '</td>';
  */
echo '<td>';
echo 'G';

echo '</td>';
echo '<td>';
echo 'V';

echo '</td>';
  
echo '</tr>';  

  /** datum der runde */
echo '<tr>';
echo '<td>';

echo '</td>';    
echo '<td>';

echo '</td>';    
  echo '<td>';

echo '</td>';  
 echo '<td>';

echo '</td>';
  foreach ( $this->rounds as $key => $value )
  {
echo '<td colspan="2" nowrap>';
echo date( "d-m", strtotime($value->round_date_first)) ;

echo '</td>';        
  }
  
  
echo '</tr>';  


/** g/v der runde */  
echo '<tr>';
echo '<td>';

echo '</td>';    
echo '<td>';

echo '</td>';    
  echo '<td>';

echo '</td>';    
  echo '<td>';

foreach ( $this->rounds as $key => $value )
  {
echo '<td>';
echo 'G';
echo '</td>';    
echo '<td>';
echo 'V';
echo '</td>';        
  }


  
echo '</td>';    




echo '</tr>'; 


//echo '<pre>'.print_r($this->ranking,true).'</pre>';  
  
foreach ( $this->ranking as $rankkey => $rankvalue ) if ( $rankvalue['teamplayerid'] )
{ 

  switch ( $rankkey )
    {
      case 0:
echo '<tr style="border-top: 4px solid black; border-left: 4px solid black; border-right: 4px solid black">';
      break;
      case 1:
      case 2:
      case 3:
      case 4:
      case 5:
      case 6:
      case 7:
      case 8:
      case 9:
      case 10:
      case 11:
      case 12:
      case 13:
      case 14:
echo '<tr style="border-left: 4px solid black; border-right: 4px solid black">';
      break;

      case 15:
echo '<tr style="border-bottom: 4px solid black; border-left: 4px solid black; border-right: 4px solid black">';
      break;

      default:
echo '<tr>';
      break;
    }


  
echo '<td>';
  $platz = $rankkey + 1;
echo $platz;
echo '</td>';
echo '<td nowrap>';
//echo $rankvalue['teamplayerid'];
$playerinfo = ($rankvalue['playerinfo'] ?? []);  

 
 //echo '<pre>'.print_r($playerinfo,true).'</pre>';  

  $player = null;
  foreach ((array) $playerinfo as $player)
					{
//echo $player->firstname . ' ' . $player->lastname.' ('.$player->knvbnr.')';
echo htmlspecialchars((string) $player->firstname . ' ' . (string) $player->lastname, ENT_QUOTES, 'UTF-8');                      
                      }
echo '</td>';  

echo '<td nowrap>';
$teaminfo = ($rankvalue['teaminfo'] ?? null);
//echo '<pre>'.print_r($teaminfo,true).'</pre>';  
  echo htmlspecialchars((string) ($teaminfo->name ?? ''), ENT_QUOTES, 'UTF-8');
echo '</td>'; 
echo '<td>';
echo htmlspecialchars((string) ($player->knvbnr ?? ''), ENT_QUOTES, 'UTF-8');
  
echo '</td>'; 
  
foreach ( $this->rounds as $key => $value )
  {
echo '<td>';
echo (int) ($rankvalue[$value->roundcode]['G'] ?? 0);
echo '</td>';

    echo '<td>';
echo (int) ($rankvalue[$value->roundcode]['V'] ?? 0);
    echo '</td>';
  }
  /**
echo '<td>';
echo $rankvalue['total'];
echo '</td>';
*/
echo '<td>';
echo $rankvalue['totalG'];
echo '</td>';

echo '<td>';
echo $rankvalue['totalV'];
echo '</td>';

   
echo '</tr>'; 
 } 
























  
?>
  </table>
</div>
<?php
echo $this->loadTemplate('jsminfo');