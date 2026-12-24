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

/**
 * French language strings for aiprovider_privateai.
 *
 * @package    aiprovider_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['instanceinfo'] = 'Ce fournisseur envoie les requêtes d\'IA de Moodle à Private AI. Les serveurs, les modèles, les limites et la journalisation se gèrent sur les pages de Private AI, aucune adresse ni clé n\'est donc nécessaire ici.';
$string['pluginname'] = 'Private AI (local)';
$string['privacy:metadata:core_ai'] = 'Les requêtes et les réponses sont enregistrées par le sous-système d\'IA de Moodle.';
$string['privacy:metadata:local_privateai'] = 'Les requêtes sont envoyées au serveur d\'IA par Private AI, qui enregistre des statistiques d\'utilisation.';
$string['routinginfo'] = 'Le modèle et le serveur sont choisis par Private AI. Modifiez-les sur la page des <a href="{$a}">plugins connectés</a>.';
$string['statusoff'] = 'Private AI n\'est pas encore activé. <a href="{$a}">Ouvrir l\'assistant de configuration</a>.';
$string['statusready'] = 'Private AI est prêt.';
$string['systeminstruction'] = 'Instruction';
$string['systeminstruction_help'] = 'Envoyée avec chaque requête de cette action pour dire au modèle quoi faire. La valeur par défaut vient de Moodle.';
