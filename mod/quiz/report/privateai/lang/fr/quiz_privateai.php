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
 * French language strings for quiz_privateai.
 *
 * @package    quiz_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['apart'] = 'Réponses à lire une par une ({$a})';
$string['apart:files'] = 'contient des fichiers';
$string['apart:formatted'] = 'contient des images, des formules ou une mise en forme particulière';
$string['apart:long'] = 'dépasse 300 caractères';
$string['apart_more'] = 'Seules les 100 premières sont listées. Utilisez l\'évaluation manuelle du test pour les autres.';
$string['apart_open'] = 'Noter la réponse {$a}';
$string['auto'] = 'Noté par Moodle';
$string['back'] = 'Toutes les questions';
$string['changemarked'] = 'Modifier aussi les {$a} déjà notées à la main';
$string['comment'] = 'Commentaire pour les étudiants (facultatif)';
$string['count'] = '{$a} réponses';
$string['count_one'] = '1 réponse';
$string['done'] = 'Noté à la main';
$string['empty'] = 'Tentatives sans réponse : {$a}. Moodle leur donne 0 point.';
$string['error:changed'] = 'Ces réponses ont changé entre-temps, par exemple parce que quelqu\'un d\'autre les a notées. Rien n\'a été enregistré. Regardez à nouveau.';
$string['error:mark'] = 'Saisissez des points de {$a->min} à {$a->max}. Rien n\'a été enregistré.';
$string['error:nothing'] = 'Choisissez au moins une façon d\'écrire la réponse. Rien n\'a été enregistré.';
$string['intro'] = 'Les réponses sont considérées comme identiques quand elles ne diffèrent que par les majuscules, le nombre d\'espaces ou un signe à la fin, comme un point. Tout le reste les distingue, y compris un signe moins ou une virgule décimale. Aucune IA n\'est utilisée et aucun point n\'est proposé.';
$string['mark'] = 'Points pour toutes les réponses choisies (jusqu\'à {$a})';
$string['match'] = 'Les majuscules comptent dans cette question, les réponses avec d\'autres majuscules sont donc séparées.';
$string['noanswers'] = 'Pas encore de réponses courtes. Cette page affiche les questions de type réponse courte et composition dès que quelqu\'un a terminé le test.';
$string['nogroups'] = 'Plus rien à noter ici.';
$string['notes'] = 'Notes pour les correcteurs';
$string['number'] = 'N°';
$string['open'] = 'Non noté';
$string['pluginname'] = 'Réponses identiques regroupées';
$string['privacy:metadata'] = 'Le rapport n\'enregistre aucune donnée personnelle. Les points et les commentaires appartiennent au test.';
$string['privateai'] = 'Réponses identiques regroupées';
$string['privateaireport'] = 'Réponses identiques regroupées';
$string['question'] = 'Question';
$string['questions'] = 'Questions à réponses écrites';
$string['right'] = 'Réponses correctes dans la question';
$string['save'] = 'Enregistrer les points pour cette réponse';
$string['saved'] = '{$a->count} réponses ont reçu {$a->mark} points.';
$string['show'] = 'Afficher les réponses';
$string['showall'] = 'Afficher toutes les réponses';
$string['showopen'] = 'Afficher seulement les réponses à noter';
$string['spellings'] = 'Écrites de ces façons. Retirez ce qui n\'est pas identique.';
$string['spellings_warning'] = 'Les majuscules peuvent changer le sens : CO n\'est pas Co. Lisez chaque ligne.';
$string['state:auto'] = '{$a->count} avec {$a->mark} points de Moodle';
$string['state:manual'] = '{$a->count} avec {$a->mark} points à la main';
$string['state:open'] = '{$a->count} pas encore notées';
$string['times'] = '{$a}×';
$string['type'] = 'Type';
