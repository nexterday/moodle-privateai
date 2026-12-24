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
 * French language strings for block_privateai.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['back'] = 'Retour au cours';
$string['cachedef_texts'] = 'Ce qu\'un modèle a écrit, pendant un jour';
$string['cachedef_waiting'] = 'Questions de l\'échauffement de chaque étudiant';
$string['client:about'] = 'Propose des idées pour la prochaine leçon, résume les discussions, repère les thèmes des feedbacks et prépare des tickets de sortie pour les enseignants.';
$string['discussion:short'] = 'Il n\'y a pas assez de messages avec du texte.';
$string['discussions'] = 'Résumer une discussion';
$string['discussions:about'] = 'Discussions que vous pouvez lire comptant au moins {$a} messages, les plus récentes en premier. Les noms des auteurs sont retirés avant l\'envoi des messages au serveur d\'IA de ce site. Les réponses privées sont exclues.';
$string['discussions:ask'] = 'Résumer';
$string['discussions:name'] = 'Résumer {$a}';
$string['discussions:none'] = 'Il n\'y a pas encore de longue discussion dans ce cours.';
$string['discussions:posts'] = '{$a} messages';
$string['draft'] = 'Faire rédiger les questions';
$string['draft:about'] = 'L\'IA écrit trois questions sur une activité et remplit le formulaire ci-dessous. Ce qui s\'y trouve est remplacé. L\'IA marque souvent une mauvaise réponse comme juste, vérifiez donc chaque question.';
$string['draft:ask'] = 'Rédiger les questions';
$string['draft:material'] = 'À propos de';
$string['draft:ready'] = 'Le brouillon est dans le formulaire. Vérifiez chaque question et la réponse marquée comme juste.';
$string['draft:topic'] = 'Thème (facultatif)';
$string['event:ticket_answered'] = 'Réponse à un ticket de sortie';
$string['event:ticket_closed'] = 'Ticket de sortie fermé';
$string['event:ticket_deleted'] = 'Ticket de sortie supprimé';
$string['event:ticket_opened'] = 'Ticket de sortie ouvert';
$string['ideas'] = 'Idées pour la leçon';
$string['ideas:ask'] = 'Proposer des idées';
$string['ideas:figures'] = 'Ces nombres ne figurent pas dans la question. L\'IA calcule souvent mal, vérifiez-les donc :';
$string['ideas:idea'] = 'Idée :';
$string['ideas:warning'] = 'L\'IA ne sait pas pourquoi les étudiants ont choisi une réponse, les raisons sont donc des suppositions. Les idées peuvent contenir des erreurs, aussi dans les nombres. Vérifiez-les avant la leçon.';
$string['lesson'] = 'Préparer la prochaine leçon';
$string['lesson:about'] = 'Les questions d\'un test que la plupart des étudiants ont ratées. Moodle compte la dernière tentative terminée de chaque étudiant. Les compositions sont exclues.';
$string['lesson:difficult'] = 'Les plus difficiles pour {$a} étudiants';
$string['lesson:noquizzes'] = 'Il n\'y a ici aucun test dont vous pouvez voir les résultats.';
$string['lesson:nothing'] = 'Aucune question n\'a été difficile pour beaucoup d\'étudiants.';
$string['lesson:quiz'] = 'Test';
$string['lesson:show'] = 'Afficher';
$string['lesson:statistics'] = 'Statistiques du test';
$string['lesson:toofew'] = '{$a->learners} étudiants ont terminé ce test. Il en faut au moins {$a->least}, car en dessous on apprend peu sur une classe.';
$string['noanswer'] = 'Le modèle n\'a pas donné de réponse utilisable. Réessayez.';
$string['obstacle'] = '{$a}';
$string['off'] = 'Les outils d\'enseignement de Private AI sont désactivés ici.';
$string['often'] = 'Mauvaise réponse la plus fréquente ({$a} fois)';
$string['opinions'] = 'Ce qui est dit dans les feedbacks';
$string['opinions:about'] = 'Questions à réponse libre des activités Feedback de ce cours, avec au moins {$a} réponses. L\'IA classe les réponses par thème, pour que vous voyiez ce que beaucoup de personnes mentionnent.';
$string['opinions:none'] = 'Aucune question d\'une activité Feedback n\'a encore assez de réponses écrites.';
$string['pluginname'] = 'Private AI classe';
$string['privacy:answer'] = 'Ce que les étudiants ont répondu aux tickets de sortie. Les enseignants voient seulement combien ont choisi chaque réponse.';
$string['privacy:answer:choices'] = 'Numéros des réponses choisies';
$string['privacy:answer:timecreated'] = 'Quand la réponse a été donnée';
$string['privacy:card'] = 'Quand un étudiant revoit une question de l\'échauffement';
$string['privacy:card:questionid'] = 'La question';
$string['privacy:card:step'] = 'Combien de fois de suite l\'étudiant l\'a sue';
$string['privacy:card:timedue'] = 'Quand elle revient';
$string['privacy:card:timemodified'] = 'Quand l\'étudiant l\'a vue pour la dernière fois';
$string['privacy:ticket'] = 'Tickets de sortie des enseignants';
$string['privacy:ticket:questions'] = 'Les questions';
$string['privacy:ticket:timecreated'] = 'Quand il a été ouvert';
$string['privacy:ticket:title'] = 'Le titre';
$string['privacy:ticket:userid'] = 'Qui l\'a ouvert';
$string['privacy:userid'] = 'L\'étudiant';
$string['privateai:addinstance'] = 'Ajouter le bloc Private AI classe';
$string['privateai:practise'] = 'Utiliser l\'échauffement et répondre aux tickets de sortie';
$string['privateai:teach'] = 'Préparer des leçons, ouvrir des tickets de sortie et faire résumer les discussions et les feedbacks';
$string['ready'] = 'Prêt.';
$string['reload'] = 'Actualiser';
$string['right'] = 'Bonne réponse';
$string['setup'] = 'Configurer';
$string['summary:cut'] = 'Seuls les {$a->read} premiers messages sur {$a->total} ont été lus.';
$string['summary:disagreements'] = 'Là où les avis divergent';
$string['summary:figures'] = 'Ces chiffres ne figurent pas dans les messages :';
$string['summary:open'] = 'Questions sans réponse';
$string['summary:points'] = 'Ce qui a été dit';
$string['summary:post'] = 'Message {$a}';
$string['summary:warning'] = 'L\'IA peut oublier ou mélanger ce qui a été dit, et elle ne remarque pas quand un message est faux. Ouvrez les messages avant de vous y fier.';
$string['themes:ask'] = 'Trouver les thèmes';
$string['themes:count'] = 'Réponses : {$a}';
$string['themes:cut'] = 'Seules {$a->read} réponses sur {$a->total} ont été lues.';
$string['themes:figures'] = 'Ces chiffres ne figurent pas dans les réponses :';
$string['themes:good'] = 'Ce qui satisfait les personnes';
$string['themes:improve'] = 'Ce que les personnes voudraient changer';
$string['themes:name'] = 'Trouver les thèmes dans les réponses à : {$a}';
$string['themes:read'] = 'Lire les réponses';
$string['themes:rest'] = 'Lisez aussi celles-ci. L\'IA n\'y a trouvé aucun thème';
$string['themes:toofew'] = 'Il faut au moins {$a} réponses écrites.';
$string['themes:warning'] = 'L\'IA peut classer une réponse sous le mauvais thème, les nombres sont donc approximatifs. Elle ne vous prévient pas quand quelqu\'un a besoin d\'aide ou insulte quelqu\'un. Lisez les réponses vous-même, surtout avant de décider quelque chose au sujet d\'une personne.';
$string['ticket'] = 'Ticket de sortie';
$string['ticket:about'] = 'Votre enseignant voit combien de personnes ont choisi chaque réponse, mais pas qui. Cela ne donne aucune note.';
$string['ticket:answer'] = 'Réponse : {$a}';
$string['ticket:answers'] = 'Réponses : {$a}.';
$string['ticket:close'] = 'Fermer maintenant';
$string['ticket:closed'] = 'Fermé le {$a}.';
$string['ticket:closes'] = 'Ouvert jusqu\'au {$a}.';
$string['ticket:default'] = 'Ticket de sortie {$a}';
$string['ticket:delete'] = 'Supprimer avec toutes les réponses';
$string['ticket:deleted'] = 'Le ticket de sortie a été supprimé.';
$string['ticket:group'] = 'Pour';
$string['ticket:isclosed'] = 'Fermé';
$string['ticket:isopen'] = 'Ouvert';
$string['ticket:late'] = 'Cette réponse ne compte pas. Le ticket est fermé, ou vous avez déjà répondu.';
$string['ticket:new'] = 'Nouveau ticket de sortie';
$string['ticket:nogroup'] = 'Vous ne faites partie d\'aucun groupe de ce cours, vous ne pouvez donc pas ouvrir de ticket de sortie.';
$string['ticket:nomaterial'] = 'Cette activité n\'a aucun texte que l\'IA puisse lire. Choisissez-en une autre.';
$string['ticket:norightoption'] = 'Cette réponse est vide.';
$string['ticket:open'] = 'Ouvrir aux étudiants';
$string['ticket:option'] = 'Réponse {$a}';
$string['ticket:options'] = 'Écrivez au moins deux réponses différentes.';
$string['ticket:over'] = 'Ce ticket de sortie est fermé.';
$string['ticket:question'] = 'Question {$a}';
$string['ticket:right'] = 'La bonne est';
$string['ticket:seconds'] = 'Ouvert pendant';
$string['ticket:send'] = 'Envoyer';
$string['ticket:tell'] = 'Les étudiants le trouvent dans le bloc, sur la page du cours. Actualisez cette page pour voir les nouvelles réponses.';
$string['ticket:text'] = 'Question';
$string['ticket:thanks'] = 'Merci. Votre réponse est prise en compte.';
$string['ticket:title'] = 'Titre';
$string['ticket:toofew'] = 'Vous verrez les résultats quand {$a} étudiants auront répondu. Avec moins de réponses, vous pourriez reconnaître leurs auteurs.';
$string['ticket:wait'] = 'Vous verrez les bonnes réponses à la fermeture du ticket : {$a}.';
$string['ticket:yours'] = 'Votre réponse';
$string['tickets'] = 'Tickets de sortie';
$string['tickets:about'] = 'Jusqu\'à trois questions à la fin d\'une leçon, pour voir ce qui a été compris. Vous voyez combien d\'étudiants ont choisi chaque réponse, mais pas qui.';
$string['tickets:all'] = 'Tous les tickets de sortie';
$string['tickets:none'] = 'Il n\'y a pas encore de ticket de sortie.';
$string['title'] = 'Apprendre et enseigner';
$string['warmup'] = 'Échauffement';
$string['warmup:about'] = 'Ce sont des questions que vous avez ratées dans un test. Elles reviennent après quelques jours, et plus tard quand vous les savez.';
$string['warmup:attempt'] = 'Voir la question dans votre tentative';
$string['warmup:busy'] = 'Vous êtes en train de faire un test. Terminez-le d\'abord, puis l\'échauffement sera de nouveau ouvert.';
$string['warmup:done'] = 'Terminé pour aujourd\'hui. Bravo !';
$string['warmup:knew'] = 'Je le savais';
$string['warmup:left'] = 'Questions aujourd\'hui : {$a}';
$string['warmup:none'] = 'Aucune question ne vous attend aujourd\'hui.';
$string['warmup:notyet'] = 'Pas encore';
$string['warmup:options'] = 'Choisissez parmi :';
$string['warmup:private'] = 'Vos enseignants ne voient pas vos résultats ici, et cela ne change aucune note. Les images et les tableaux ne sont affichés que dans votre tentative.';
$string['warmup:show'] = 'Voir la réponse';
$string['warmup:start'] = 'Commencer l\'échauffement';
$string['warmup:think'] = 'Pensez d\'abord à la réponse, puis regardez.';
$string['warmup:waiting'] = 'Questions pour un court échauffement : {$a}';
$string['warmup:yours'] = 'Ce que vous avez répondu au test';
$string['working'] = 'L\'IA travaille. Cela peut prendre une minute.';
$string['wrong'] = 'Faux : {$a->count} sur {$a->of} ({$a->percent} %)';
