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
 * French language strings for tool_privateai_workflows.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['about:copy'] = 'Quand quelqu\'un crée un nouveau cours à partir de celui-ci, le bilan du cours cherche les anciennes dates, les liens morts et les fichiers manquants dans la copie et prévient ses enseignants. Aucune IA n\'est nécessaire.';
$string['about:reply'] = 'Quand personne n\'a répondu à un nouveau sujet dans un forum, l\'IA rédige un brouillon de réponse à partir des documents du cours. Vous le vérifiez et le publiez sous votre nom.';
$string['about:sheet'] = 'Quand la note d\'un étudiant à un test est basse, l\'IA rédige un brouillon de fiche de révision sur les questions ratées. Vous la vérifiez et l\'envoyez à l\'étudiant.';
$string['allowed'] = 'Recettes autorisées';
$string['allowed_desc'] = 'Les enseignants ne peuvent activer que celles-ci. La recette des fiches de révision consulte les notes des étudiants. Vérifiez que vos règles de protection des données le permettent, et informez-en les étudiants.';
$string['allquizzes'] = 'Tous les tests';
$string['anyquiz'] = 'n\'importe quel test';
$string['blank:hours'] = 'Heures sans réponse';
$string['blank:hours_help'] = 'De 1 à 336 heures. Les week-ends comptent aussi.';
$string['blank:limit'] = 'Au maximum par jour';
$string['blank:limit_help'] = 'La recette n\'en prépare pas plus en 24 heures. Le reste attend le lendemain. Vous recevez au maximum trois messages par jour, quel que soit le nombre de brouillons.';
$string['blank:percent'] = 'Note inférieure à (pour cent)';
$string['blank:percent_help'] = 'Pourcentage de la note maximale du test. La note est celle que Moodle calcule à partir de toutes les tentatives. Les tests qui doivent encore être corrigés à la main comptent dès que leur note est là.';
$string['blank:quiz'] = 'Test';
$string['blank:quiz_help'] = 'Choisissez un test, ou tous les tests du cours.';
$string['change'] = 'Modifier';
$string['check'] = 'Vérifier';
$string['checkname'] = 'Vérifier : {$a}';
$string['client:about'] = 'Prépare des brouillons pour les enseignants quand quelque chose se passe dans un cours.';
$string['dismiss'] = 'Jeter';
$string['dismissed'] = 'Le brouillon a été jeté.';
$string['draft:reply'] = 'Réponse';
$string['draft:sheet'] = 'Fiche de révision';
$string['drafts'] = 'En attente de votre part';
$string['error:activityhidden'] = 'L’étudiant ne peut pas ouvrir cette activité pour le moment.';
$string['error:done'] = 'Ce brouillon a déjà été traité.';
$string['error:empty'] = 'Il n\'y a pas encore de texte.';
$string['error:gradehidden'] = 'L’étudiant ne peut pas encore voir la note de ce test, et une fiche de révision la révélerait. Réessayez lorsque les options de relecture du test et le carnet de notes montrent la note.';
$string['error:hold'] = 'L’envoi n’est pas possible maintenant. {$a}';
$string['error:left'] = 'L’étudiant n’est plus actif dans ce cours, ou l’activité n’existe plus.';
$string['error:nosheet'] = 'Cette fiche de révision n\'est pas disponible.';
$string['error:notposted'] = 'La réponse n\'a pas pu être publiée. {$a}';
$string['error:range'] = 'Veuillez saisir un nombre de {$a->least} à {$a->most}.';
$string['error:recipe'] = 'Cette recette n\'existe pas.';
$string['event:draft_dismissed'] = 'Brouillon d\'une recette automatique jeté';
$string['event:draft_released'] = 'Brouillon d\'une recette automatique publié ou envoyé';
$string['event:recipe_switched'] = 'Recette automatique activée ou désactivée';
$string['evidence'] = 'Sur quoi repose le brouillon';
$string['exercise'] = 'Cela ressemble à un exercice. Le brouillon risque de donner la solution.';
$string['failedabout'] = 'Aucun brouillon n\'a pu être rédigé. Vous pouvez en écrire un vous-même, ou jeter celui-ci.';
$string['history'] = 'Ce qui a été fait';
$string['intro'] = 'Une recette surveille le cours pour vous et prépare quelque chose. Rien n\'arrive à un étudiant avant qu\'un enseignant l\'ait lu.';
$string['keepdays'] = 'Durée de conservation (jours)';
$string['keepdays_desc'] = 'Les brouillons et les fiches de révision sont supprimés après ce délai, d\'au moins 30 jours. Les réponses dans les forums restent.';
$string['message:copy'] = 'Le cours copié {$a->course} a été vérifié';
$string['message:copy_body'] = 'Le bilan du cours a cherché dans {$a->course} les anciennes dates, les liens morts et les fichiers manquants. Endroits à regarder : {$a->count}. Les liens vers d\'autres sites web sont vérifiés un peu plus tard.';
$string['message:copy_link'] = 'Ouvrir le bilan';
$string['message:ready'] = 'Des brouillons vous attendent dans {$a->course}';
$string['message:ready_body'] = 'Brouillons qui vous attendent dans {$a->course} : {$a->count}. Rien n\'est publié ni envoyé avant que vous l\'ayez vérifié.';
$string['message:ready_link'] = 'Vérifier les brouillons';
$string['message:sheet'] = 'Une fiche de révision pour vous : {$a->quiz}';
$string['message:sheet_body'] = 'Votre enseignant dans {$a->course} vous a envoyé une fiche de révision sur {$a->quiz}.';
$string['message:sheet_link'] = 'Lire la fiche de révision';
$string['messageprovider:ready'] = 'Brouillons de recettes automatiques qui vous attendent';
$string['messageprovider:sheet'] = 'Fiches de révision de votre enseignant';
$string['missing'] = 'Il n\'y a pas de brouillon, car les documents ne semblent pas répondre à cela. Vous pouvez écrire une réponse vous-même.';
$string['nocheckup'] = 'Le plugin du bilan du cours n\'est pas installé.';
$string['nodrafts'] = 'Aucun brouillon ne vous attend.';
$string['nomaterial'] = 'Rien à ce sujet n\'a été trouvé dans les documents que cet étudiant peut voir.';
$string['noquestions'] = 'Aucune question de la dernière tentative n\'était clairement fausse.';
$string['notactive'] = 'Désactivée';
$string['notallowed'] = 'Les administrateurs n\'autorisent pas cette recette.';
$string['note'] = 'Mention de l\'IA';
$string['note:add'] = 'Indiquer que l\'IA a rédigé le brouillon';
$string['note:text'] = 'Rédigé avec l\'IA et vérifié par un enseignant.';
$string['note_help'] = 'Ajoute une phrase pour que les lecteurs sachent comment le texte a été produit.';
$string['off'] = 'L\'IA pour les enseignants est désactivée ici, cette recette ne prépare donc rien.';
$string['on'] = 'Activée';
$string['opentopic'] = 'Ouvrir le sujet';
$string['outdated:reply'] = 'Quelqu\'un a répondu entre-temps. Regardez d\'abord le sujet.';
$string['outdated:sheet'] = 'La note de l\'étudiant n\'est plus sous votre limite.';
$string['ownerleft'] = 'Cette recette a été désactivée, car la personne qui l\'avait activée ne peut plus utiliser les recettes dans ce cours.';
$string['paused'] = 'Suspendre toutes les recettes';
$string['paused_desc'] = 'Aucune recette ne fait quoi que ce soit sur tout le site. Les brouillons prêts restent, et les enseignants peuvent encore les publier ou les envoyer.';
$string['pausednow'] = 'Les administrateurs ont suspendu toutes les recettes sur ce site.';
$string['pluginname'] = 'Recettes automatiques';
$string['preview'] = 'Aperçu';
$string['preview:about'] = 'L\'aperçu utilise la même recherche que la recette. Rien n\'est préparé ni envoyé. La semaine prochaine peut être différente.';
$string['preview:busiest'] = 'Maximum en une journée : {$a}.';
$string['preview:count'] = 'Au cours des sept derniers jours : {$a}';
$string['preview:more'] = 'Et {$a} de plus.';
$string['preview:toomany'] = 'Votre limite est de {$a}, certains auraient donc attendu le lendemain.';
$string['privacy:item'] = 'Ce que les recettes ont trouvé et préparé';
$string['privacy:item:content'] = 'Le brouillon ou la fiche de révision';
$string['privacy:item:doneby'] = 'Enseignant qui l\'a publié, envoyé ou jeté';
$string['privacy:item:label'] = 'Sujet du forum ou nom du test';
$string['privacy:item:timecreated'] = 'Quand cela a été trouvé';
$string['privacy:item:userid'] = 'Étudiant concerné';
$string['privacy:rule'] = 'Recettes activées dans un cours';
$string['privacy:rule:timeactive'] = 'Quand elle a été activée';
$string['privacy:rule:userid'] = 'Qui l\'a activée';
$string['privateai_workflows:manage'] = 'Utiliser les recettes automatiques';
$string['recipe:copy'] = 'Vérifier les cours copiés';
$string['recipe:reply'] = 'Répondre aux questions restées sans réponse';
$string['recipe:sheet'] = 'Fiche de révision après un test faible';
$string['recipes'] = 'Recettes automatiques';
$string['release:reply'] = 'Publier la réponse';
$string['release:sheet'] = 'Envoyer à l\'étudiant';
$string['released:reply'] = 'La réponse a été publiée.';
$string['released:sheet'] = 'La fiche de révision a été envoyée.';
$string['reply:subject'] = 'Re : {$a}';
$string['review:reply'] = 'Vérifier une réponse';
$string['review:sheet'] = 'Vérifier une fiche de révision';
$string['sentence:copy'] = 'Quand un cours est créé à partir de celui-ci, la copie est vérifiée. Au maximum <strong>{$a->limit}</strong> par jour.';
$string['sentence:reply'] = 'Quand un sujet d\'un étudiant n\'a pas de réponse après <strong>{$a->hours} heures</strong>, un brouillon est préparé. Au maximum <strong>{$a->limit}</strong> par jour.';
$string['sentence:sheet'] = 'Quand la note à <strong>{$a->quiz}</strong> est inférieure à <strong>{$a->percent} %</strong>, une fiche de révision est préparée. Au maximum <strong>{$a->limit}</strong> par jour.';
$string['setup'] = 'Configurer';
$string['setupname'] = 'Configurer : {$a}';
$string['setuprecipe'] = 'Configurer';
$string['sheet'] = 'Fiche de révision';
$string['sheet:intro'] = 'Votre enseignant vous a envoyé ceci pour vous aider à réviser. Seuls vous et les enseignants de ce cours pouvez le lire.';
$string['sheet:points'] = 'Points clés';
$string['sheet:practice'] = 'Pour réfléchir';
$string['sheet:sources'] = 'Pour en savoir plus';
$string['sheet:terms'] = 'Termes';
$string['sheet:title'] = 'Fiche de révision : {$a}';
$string['somebody'] = 'Une personne qui n\'est plus là';
$string['state:dismissed'] = 'Jeté';
$string['state:done_copy'] = 'Vérifié';
$string['state:done_reply'] = 'Publiée';
$string['state:done_sheet'] = 'Envoyée';
$string['state:dropped'] = 'Plus nécessaire';
$string['state:failed'] = 'Échec';
$string['state:ready'] = 'Vous attend';
$string['switchedoff'] = 'La recette est désactivée. Les brouillons prêts restent.';
$string['switchedon'] = 'La recette est activée. Elle ne regarde que ce qui se passe à partir de maintenant.';
$string['switchedonby'] = 'Activée par {$a}.';
$string['switchoff'] = 'Désactiver';
$string['switchoffname'] = 'Désactiver : {$a}';
$string['switchon'] = 'Enregistrer et activer';
$string['task:prepare'] = 'Préparer les brouillons d\'une recette automatique';
$string['task:watch'] = 'Chercher du travail pour les recettes automatiques';
$string['unsupported'] = 'Ces chiffres ne figurent pas dans les documents : {$a}. Vérifiez-les.';
$string['warning:reply'] = 'L\'IA peut se tromper, et les étudiants prennent votre réponse comme venant de vous. Il lui arrive souvent de recopier correctement une règle puis de se tromper sur ce qui en découle. Comparez chaque brouillon avec les documents avant de le publier.';
$string['warning:sheet'] = 'Une note basse peut avoir bien des raisons, et l\'IA n\'en connaît aucune. Décidez pour chaque étudiant si une fiche est utile. L\'IA peut se tromper, lisez donc d\'abord la fiche. Les étudiants remarquent que vous connaissez leur résultat, attendez donc qu\'ils puissent aussi le voir.';
