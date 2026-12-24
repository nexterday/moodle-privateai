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
 * French language strings for qbank_privateai.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['check'] = 'Vérifier les questions avec l\'IA';
$string['check:advice'] = 'Ce sont des indications, pas des décisions. L\'IA manque des problèmes et en voit parfois là où il n\'y en a pas.';
$string['check:again'] = 'Vérifier à nouveau';
$string['check:changed'] = 'Le test a changé depuis cette vérification. Vérifiez à nouveau pour avoir une image complète.';
$string['check:count'] = 'Questions';
$string['check:edit'] = 'Modifier';
$string['check:estimate'] = 'estimation';
$string['check:failed'] = 'La vérification n\'a pas fonctionné. Réessayez, ou demandez à votre administrateur si cela persiste.';
$string['check:incomplete'] = 'Ce test est très long. Chaque question a été vérifiée, mais seules les premières ont été comparées entre elles par l\'IA.';
$string['check:intro'] = 'Voyez à quel point les questions de ce test sont exigeantes, et faites-les vérifier pour repérer les formulations peu claires, les biais et les questions qui donnent la réponse d\'une autre. Rien n\'est modifié dans votre test.';
$string['check:last'] = 'Dernière vérification : {$a}';
$string['check:level'] = 'Niveau';
$string['check:levels'] = 'Niveaux de réflexion';
$string['check:levels_about'] = 'Les niveaux viennent des tags des questions, par exemple « Bloom: apply ». Pour les questions sans un tel tag, la vérification estime le niveau.';
$string['check:marks'] = 'Points';
$string['check:nofindings'] = 'Rien n\'est ressorti. Bravo.';
$string['check:noquestions'] = 'Il n\'y a pas encore de question à vérifier dans ce test.';
$string['check:question'] = '{$a->number}. {$a->name}';
$string['check:questions'] = 'Questions';
$string['check:random'] = 'Questions aléatoires : {$a}. Elles diffèrent à chaque tentative et ne font pas partie de cette vérification.';
$string['check:share'] = 'Part des questions';
$string['check:start'] = 'Vérifier les questions';
$string['check:suggestion'] = 'Proposition :';
$string['check:waiting'] = 'Les questions sont vérifiées en arrière-plan. Vous pouvez quitter cette page. Un message vous informe quand la vérification est terminée.';
$string['client:about'] = 'Rédige des questions pour la banque de questions à partir des documents du cours, et vérifie les questions d\'un test.';
$string['error:category'] = 'Cette catégorie n\'appartient pas à cette banque de questions. Choisissez-en une autre.';
$string['error:gone'] = 'Cette liste de questions n\'existe plus. Les listes sont supprimées 90 jours après leur dernière modification.';
$string['error:noanswer'] = 'Le modèle n\'a rédigé aucune question exploitable. Réessayez avec plus de contenu ou moins de questions.';
$string['error:nomaterial'] = 'Aucun texte à partir duquel rédiger des questions n\'a été trouvé. Choisissez d\'autres activités ou un autre sujet.';
$string['error:noquestions'] = 'Il n\'y a aucune question à vérifier dans ce test.';
$string['error:notallowed'] = 'Vous n\'avez plus le droit de faire cela ici.';
$string['error:notyours'] = 'Cette liste appartient à quelqu\'un d\'autre.';
$string['error:off'] = 'Private AI n\'est pas disponible pour les enseignants ici.';
$string['event:questionssaved'] = 'Questions rédigées enregistrées';
$string['event:questionswritten'] = 'Questions rédigées';
$string['event:quizchecked'] = 'Questions du test vérifiées';
$string['finding:bias'] = 'Biais possible';
$string['finding:leak'] = 'Donne une réponse';
$string['finding:leak_text'] = 'Ces mots sont la bonne réponse à l\'autre question.';
$string['finding:leak_to'] = '(question {$a})';
$string['finding:wording'] = 'Formulation peu claire';
$string['hint:low'] = 'La plupart des questions demandent de mémoriser ou de comprendre. Si votre cours entraîne aussi à appliquer et à juger, ajoutez des questions de niveaux supérieurs.';
$string['hint:single'] = 'Toutes les questions sont au même niveau. Un mélange montre mieux ce que les étudiants savent faire.';
$string['level:analyse'] = 'Analyser';
$string['level:analyse_about'] = 'Trouver des causes, des régularités et des relations';
$string['level:apply'] = 'Appliquer';
$string['level:apply_about'] = 'Utiliser une règle ou une méthode dans une situation nouvelle';
$string['level:create'] = 'Créer';
$string['level:create_about'] = 'Planifier ou produire quelque chose de nouveau';
$string['level:evaluate'] = 'Évaluer';
$string['level:evaluate_about'] = 'Juger selon des critères et justifier';
$string['level:none'] = 'Pas encore connu';
$string['level:remember'] = 'Mémoriser';
$string['level:remember_about'] = 'Restituer des faits, des termes et des définitions';
$string['level:understand'] = 'Comprendre';
$string['level:understand_about'] = 'Expliquer, comparer ou résumer des idées';
$string['message:check'] = 'Votre test a été vérifié : {$a}';
$string['message:check_body'] = 'La vérification de vos questions est terminée : {$a}';
$string['message:failed'] = 'Cela n\'a pas fonctionné : {$a}';
$string['message:failed_body'] = 'Le travail demandé n\'a pas pu être terminé. Ouvrez la page pour voir pourquoi. Il concerne : {$a}';
$string['message:write'] = 'Vos questions sont prêtes : {$a}';
$string['message:write_body'] = 'Les questions demandées sont rédigées et attendent votre vérification. Elles concernent : {$a}';
$string['messageprovider:finished'] = 'Questions rédigées ou vérifiées par l\'IA';
$string['obstacle:connections'] = 'Ouvrir la page Connexions';
$string['pluginname'] = 'Questions Private AI';
$string['privacy:metadata:hub'] = 'Le plugin local_privateai envoie les documents du cours et les questions au Private AI Engine et aux serveurs IA de ce site.';
$string['privacy:metadata:jobs'] = 'Les questions rédigées pour une personne, et les vérifications de tests qu\'elle a demandées';
$string['privacy:metadata:jobs:kind'] = 'Si des questions ont été rédigées ou un test vérifié';
$string['privacy:metadata:jobs:params'] = 'Ce qui a été demandé : activités, sujet, nombre de questions et niveaux';
$string['privacy:metadata:jobs:result'] = 'Les questions rédigées, ou ce que la vérification a trouvé';
$string['privacy:metadata:jobs:status'] = 'Si c\'est terminé';
$string['privacy:metadata:jobs:timecreated'] = 'La date de la demande';
$string['privacy:metadata:jobs:timemodified'] = 'La date de la dernière modification';
$string['privacy:metadata:jobs:userid'] = 'La personne qui l\'a demandé';
$string['privacy:metadata:message'] = 'Un message informe les personnes que le travail demandé est terminé.';
$string['privacy:metadata:question'] = 'Les questions enregistrées appartiennent à la banque de questions.';
$string['privateai:generate'] = 'Faire rédiger et vérifier des questions par l\'IA';
$string['review'] = 'Vérifier les questions rédigées';
$string['review:back'] = 'Rédiger d\'autres questions';
$string['review:category'] = 'Enregistrer dans cette catégorie';
$string['review:delete'] = 'Supprimer cette liste';
$string['review:deleted'] = 'La liste a été supprimée. Les questions que vous avez enregistrées sont toujours dans la banque de questions.';
$string['review:empty'] = 'Aucun texte n\'a été trouvé dans : {$a}';
$string['review:explanation'] = 'Explication :';
$string['review:failed'] = 'Les questions n\'ont pas pu être rédigées. Supprimez cette liste et recommencez, ou demandez à votre administrateur si cela persiste.';
$string['review:incomplete'] = 'Il y avait plus de contenu que ce qui pouvait être lu en une fois, seul le début des textes les plus longs a donc été utilisé.';
$string['review:intro'] = 'L\'IA fait des erreurs. Lisez chaque question et ses réponses, et décochez celles que vous ne voulez pas. Vous pourrez modifier les textes dans la banque de questions après l\'enregistrement.';
$string['review:issaved'] = 'Enregistrée';
$string['review:level'] = 'Niveau de la question {$a}';
$string['review:missing'] = 'Seules {$a->written} questions sur {$a->wanted} étaient assez bonnes pour être affichées. Plus de contenu ou moins de questions peut aider.';
$string['review:nothing'] = 'Aucune question n\'a été choisie, rien n\'a donc été enregistré.';
$string['review:pair'] = '{$a->item} → {$a->match}';
$string['review:pick'] = 'Enregistrer la question {$a}';
$string['review:progress'] = 'Rédigées jusqu\'ici : {$a->written} sur {$a->wanted}';
$string['review:question'] = 'Question {$a}';
$string['review:right'] = 'Juste :';
$string['review:save'] = 'Enregistrer dans la banque de questions';
$string['review:saved'] = 'Questions enregistrées : {$a}.';
$string['review:source'] = 'Source : {$a}';
$string['review:status'] = 'Enregistrer comme';
$string['review:status_about'] = 'Les brouillons ne peuvent pas être ajoutés à un test tant que vous ne les avez pas mis à l\'état prêt dans la banque de questions. Pour un examen qui compte, faites-les vérifier par une deuxième personne.';
$string['review:status_draft'] = 'Brouillon';
$string['review:status_ready'] = 'Prête à l\'emploi';
$string['review:tobank'] = 'Ouvrir la banque de questions';
$string['review:waiting'] = 'Vos questions sont rédigées en arrière-plan. Vous pouvez quitter cette page. Un message vous informe quand elles sont prêtes.';
$string['review:wrong'] = 'Faux :';
$string['state:done'] = 'Prête à vérifier';
$string['state:failed'] = 'N\'a pas fonctionné';
$string['state:queued'] = 'En cours de rédaction';
$string['task:cleanup'] = 'Supprimer les anciennes listes de questions rédigées et les anciennes vérifications';
$string['task:runjob'] = 'Rédiger ou vérifier des questions';
$string['write'] = 'Rédiger des questions avec l\'IA';
$string['write:activities'] = 'Contenu';
$string['write:activities_help'] = 'Les questions sont rédigées à partir du texte de ces activités. Sans choix, tout le cours est parcouru à la recherche de votre sujet.';
$string['write:activity'] = '{$a->section} : {$a->name}';
$string['write:badcount'] = 'Choisissez entre 1 et {$a} questions au total.';
$string['write:counts'] = 'Nombre de questions';
$string['write:earlier'] = 'Questions déjà rédigées pour vous';
$string['write:intro'] = 'Choisissez des contenus de votre cours et le nombre de questions souhaité. Vous regardez chaque question avant que quoi que ce soit soit enregistré dans la banque de questions.';
$string['write:levels'] = 'Niveaux de réflexion';
$string['write:levels_about'] = 'Les questions alternent entre les niveaux que vous choisissez. Chaque question reçoit un tag indiquant son niveau.';
$string['write:new'] = 'Nouvelles questions';
$string['write:nolevels'] = 'Choisissez au moins un niveau.';
$string['write:nomaterial'] = 'Choisissez au moins une activité ci-dessus, ou saisissez un sujet à rechercher dans le cours.';
$string['write:questions'] = 'Questions : {$a}';
$string['write:start'] = 'Rédiger les questions';
$string['write:topic'] = 'Sujet';
$string['write:topic_help'] = 'Ce sur quoi les questions doivent porter, par exemple « comment les rivières façonnent les vallées ». Vous pouvez laisser vide si vous avez choisi des contenus.';
$string['write:wholecourse'] = 'Tout le cours';
