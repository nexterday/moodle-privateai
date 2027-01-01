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
 * French language strings for assignfeedback_privateai.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allowhints'] = 'Autoriser les conseils avant la remise';
$string['allowhints_help'] = 'Les enseignants peuvent permettre aux étudiants de demander des conseils sur un brouillon, devoir par devoir. Chaque demande interroge le modèle une fois pour chaque critère de la grille d\'évaluation ou du guide d\'évaluation.';
$string['batch:label'] = 'Préparer des brouillons de feedback';
$string['batch:question'] = 'Faire préparer un brouillon de feedback pour les remises sélectionnées ? Cela s\'exécute en arrière-plan. Vous recevez un message à la fin. Les étudiants ne voient rien tant que vous n\'avez pas vérifié un brouillon et ne l\'avez pas enregistré comme votre feedback.';
$string['batch:start'] = 'Préparer les brouillons';
$string['batch:title'] = 'Préparer des brouillons de feedback';
$string['card:again'] = 'Refaire le brouillon';
$string['card:approved'] = 'Utilisé dans le feedback';
$string['card:draft'] = 'Brouillon';
$string['card:evidence'] = 'Tiré du travail';
$string['card:incomplete'] = 'Seule une partie du travail a pu être lue. Regardez le reste vous-même.';
$string['card:outdated'] = 'Le travail a changé depuis';
$string['card:suggestion'] = 'Proposition :';
$string['card:use'] = 'Utiliser ce brouillon';
$string['client:about'] = 'Prépare des brouillons de feedback pour les correcteurs des devoirs, ainsi que des grilles et guides d\'évaluation.';
$string['default'] = 'Activé par défaut';
$string['default_help'] = 'Si activé, le brouillon de feedback sera proposé dans tous les nouveaux devoirs.';
$string['enabled'] = 'Feedback préparé par Private AI';
$string['enabled_help'] = 'Si activé, les correcteurs peuvent faire préparer un brouillon de feedback pour chaque critère. Un brouillon est une proposition pour le correcteur. Les étudiants ne voient que ce que le correcteur a vérifié et enregistré.';
$string['error:empty'] = 'Il n\'y a aucun texte à lire dans cette remise.';
$string['error:formexists'] = 'Ce devoir a déjà un formulaire de ce type. Il n\'a pas été modifié.';
$string['error:hintslate'] = 'Le serveur IA n\'a pas été libre pendant une journée entière.';
$string['error:hintsoff'] = 'Ce devoir ne propose pas de conseils.';
$string['error:logclosed'] = 'Les remises sont fermées, cette liste ne peut donc plus être modifiée.';
$string['error:logfull'] = 'Vous avez atteint le nombre d\'entrées pour un devoir.';
$string['error:lognotasked'] = 'Ce devoir ne demande pas comment vous avez utilisé l\'IA.';
$string['error:longnotes'] = 'Les notes sont trop longues. {$a} caractères au plus sont possibles.';
$string['error:noanswer'] = 'Le modèle n\'a donné aucune réponse exploitable. Réessayez.';
$string['error:nocriterion'] = 'Ce critère n\'existe plus. Rechargez la page.';
$string['error:nonotes'] = 'Écrivez d\'abord quelques notes.';
$string['error:nosubmission'] = 'Rien n\'a encore été remis, il n\'y a donc rien à préparer.';
$string['error:notenabled'] = 'Le brouillon de feedback n\'est pas activé dans ce devoir.';
$string['error:notyourlearner'] = 'Vous ne notez pas cet étudiant.';
$string['error:off'] = 'Private AI n\'est pas disponible pour les enseignants ici.';
$string['error:resting'] = '{$a}';
$string['error:scanpending'] = 'Les pages numérisées sont encore en cours de lecture. Réessayez plus tard.';
$string['error:unreadable'] = 'Les fichiers de cette remise ne contiennent aucun texte lisible.';
$string['event:draftapproved'] = 'Brouillon de feedback utilisé';
$string['event:draftcreated'] = 'Brouillon de feedback préparé';
$string['event:gradingformdrafted'] = 'Brouillon de formulaire d\'évaluation préparé';
$string['event:hintsrequested'] = 'Conseils sur un brouillon demandés';
$string['event:logentrycreated'] = 'Entrée sur l\'usage de l\'IA ajoutée';
$string['event:logentrydeleted'] = 'Entrée sur l\'usage de l\'IA retirée';
$string['fill:done'] = 'Le brouillon pour « {$a} » est dans le formulaire. Vérifiez-le, modifiez ce que vous voulez, puis enregistrez.';
$string['fill:nofield'] = 'Il n\'y a pas de champ pour ce texte, car les commentaires de feedback sont désactivés dans ce devoir. Vous pouvez copier le texte.';
$string['form:criteria'] = 'Nombre de critères';
$string['form:done'] = 'Voici un brouillon. Vérifiez chaque ligne, puis enregistrez-le pour qu\'il soit prêt à l\'emploi.';
$string['form:intro'] = 'Le brouillon est rédigé à partir de la description du devoir et de vos notes. Il s\'ouvre dans l\'éditeur habituel, où vous pouvez tout modifier avant que quiconque soit noté avec.';
$string['form:levels'] = 'Niveaux pour chaque critère';
$string['form:notes'] = 'Ce qui compte pour vous';
$string['form:notes_help'] = 'Par exemple ce que vous avez enseigné, ce que les étudiants doivent montrer, ou les critères que vous voulez avoir dans tous les cas.';
$string['form:offer_guide'] = 'Vous pouvez commencer par un brouillon de guide d\'évaluation préparé à partir de la description du devoir.';
$string['form:offer_rubric'] = 'Vous pouvez commencer par un brouillon de grille d\'évaluation préparé à partir de la description du devoir.';
$string['form:start'] = 'Préparer un brouillon';
$string['form:title_guide'] = 'Préparer un brouillon de guide d\'évaluation';
$string['form:title_rubric'] = 'Préparer un brouillon de grille d\'évaluation';
$string['guidance'] = 'Notes pour le brouillon de feedback';
$string['guidance_help'] = 'Ce que contient une bonne réponse, les erreurs typiques ou le ton que vous aimez. Sert seulement à préparer le brouillon de feedback. Les étudiants ne voient jamais ces notes.';
$string['hints'] = 'Conseils sur votre brouillon';
$string['hints:ask'] = 'Obtenir des conseils';
$string['hints:choose'] = 'Vous pouvez marquer chaque conseil ou le laisser tel quel. Ce que vous voulez modifier s\'ajoute à votre liste pour ce brouillon. Vous seul voyez vos marques et votre liste, pas vos enseignants.';
$string['hints:closed'] = 'Vous ne pouvez plus demander de conseils pour ce devoir.';
$string['hints:days'] = 'Conseils : jusqu\'à';
$string['hints:days_help'] = 'Après cela, les étudiants ne peuvent plus en demander. Les prolongations individuelles comptent. Sans date de remise, les conseils prennent fin à la fermeture des remises.';
$string['hints:daysbefore'] = 'Jours avant la date de remise : {$a}';
$string['hints:done'] = 'Fait';
$string['hints:failed'] = 'Cela n\'a pas fonctionné cette fois, et l\'essai ne compte pas.';
$string['hints:fine'] = 'Rien trouvé. Il peut tout de même y avoir des erreurs.';
$string['hints:incomplete'] = 'Une partie de votre brouillon n\'a pas pu être lue, par exemple une image, ou il était trop long.';
$string['hints:intro'] = 'L\'IA lit le brouillon que vous avez enregistré dans ce devoir et montre où il manque peut-être quelque chose. C\'est vous qui décidez quoi changer.';
$string['hints:left'] = 'Essais restants : {$a}.';
$string['hints:list'] = 'Votre liste pour ce brouillon';
$string['hints:log'] = 'Votre enseignant demande comment vous avez utilisé l\'IA. Ajoutez que vous avez utilisé ces conseils :';
$string['hints:look'] = 'Regardez à nouveau ce passage :';
$string['hints:nodraft'] = 'Enregistrez d\'abord un brouillon dans le devoir.';
$string['hints:noform'] = 'Les conseils avant la remise sont activés, mais les étudiants ne les voient pas encore. Il leur faut une grille d\'évaluation ou un guide d\'évaluation prêt à l\'emploi.';
$string['hints:nonleft'] = 'Vous avez utilisé tous vos essais.';
$string['hints:notshared'] = 'Vos enseignants voient combien de fois vous avez utilisé les conseils, mais pas les conseils.';
$string['hints:of'] = 'Conseils du {$a}';
$string['hints:offer'] = 'Vous pouvez obtenir des conseils sur votre brouillon avant de le remettre.';
$string['hints:open'] = 'Conseils sur votre brouillon';
$string['hints:outdated'] = 'Vous avez modifié votre brouillon depuis.';
$string['hints:quiz'] = 'Vous avez une tentative de test en cours dans ce cours. Vous pourrez demander des conseils après l\'avoir envoyée.';
$string['hints:reload'] = 'Regarder à nouveau';
$string['hints:setting'] = 'Conseils avant la remise';
$string['hints:setting_help'] = 'Les étudiants peuvent demander à l\'IA des conseils sur leur brouillon. Ils voient, pour chaque critère de votre grille ou guide d\'évaluation, où il manque peut-être quelque chose, mais ni points ni texte à copier. Il faut pour cela une grille d\'évaluation ou un guide d\'évaluation. Les étudiants voient les noms de ses critères, et les conseils peuvent montrer ce que les critères demandent, même si vous cachez le formulaire avant l\'évaluation. Vos notes pour le brouillon de feedback et les textes destinés aux correcteurs ne sont pas utilisés.

Les conseils sont souvent faux. Dites à vos étudiants que de bons conseils ne signifient pas une bonne note.';
$string['hints:shared'] = 'Vos enseignants peuvent lire ces conseils et voir combien de fois vous les avez utilisés.';
$string['hints:sharedsetting'] = 'Conseils : les enseignants peuvent les lire';
$string['hints:sharedsetting_help'] = 'Vous voyez toujours combien de fois un étudiant a utilisé les conseils. Avec « Oui », vous pouvez aussi lire les conseils, et les étudiants en sont informés avant de demander. Un changement ne vaut que pour les conseils demandés ensuite.';
$string['hints:skip'] = 'Ne convient pas';
$string['hints:take'] = 'Je vais le modifier';
$string['hints:toend'] = 'Fermeture des remises';
$string['hints:tries'] = 'Conseils : nombre d\'essais';
$string['hints:unsaid'] = 'Quelque chose semble manquer ou être faux ici. Comparez votre brouillon avec le critère.';
$string['hints:until'] = 'Vous pouvez en demander jusqu\'au {$a}.';
$string['hints:waiting'] = 'Votre brouillon est en cours de lecture. Cela peut prendre quelques minutes, et plus longtemps quand beaucoup d\'autres demandent. Vous recevrez un message.';
$string['hints:warning'] = 'Les conseils peuvent être faux. Ils peuvent manquer une erreur, et ils trouvent souvent quelque chose dans une partie déjà bonne. De bons conseils ne signifient pas une bonne note : c\'est votre enseignant qui juge votre travail, pas l\'IA.';
$string['log'] = 'Comment j\'ai utilisé l\'IA';
$string['log:add'] = 'Ajouter';
$string['log:added'] = 'Ajouté.';
$string['log:ask'] = 'Votre enseignant demande comment vous avez utilisé l\'IA pour ce devoir.';
$string['log:back'] = 'Retour au devoir';
$string['log:deleted'] = 'Retiré.';
$string['log:intro'] = 'Dites avec vos propres mots où l\'IA vous a aidé. Votre enseignant voit cette liste quand il note votre travail. Rien n\'est ajouté automatiquement, et vos conversations avec l\'assistant du cours restent privées.';
$string['log:none'] = 'Vous n\'avez encore rien ajouté. Si vous n\'avez pas utilisé d\'IA, ce n\'est pas nécessaire.';
$string['log:note'] = 'Ce que vous en avez fait';
$string['log:note_help'] = 'Par exemple ce que vous avez demandé, ce que vous avez gardé, et ce que vous avez modifié ou vérifié vous-même.';
$string['log:open'] = 'Dire comment vous avez utilisé l\'IA (entrées : {$a})';
$string['log:purpose'] = 'Ce à quoi cela a servi';
$string['log:remove'] = 'Retirer';
$string['log:tool'] = 'Outil';
$string['log:tool_help'] = 'Par exemple l\'assistant du cours, un chatbot, ou un outil de traduction ou de grammaire.';
$string['message:body'] = 'Les brouillons de feedback que vous avez demandés dans « {$a} » sont terminés. Vérifiez-les avant de les enregistrer comme votre feedback.';
$string['message:failed'] = 'Remises sans brouillon : {$a}. La vue d\'ensemble indique pourquoi.';
$string['message:hints'] = 'Conseils sur votre brouillon pour « {$a} »';
$string['message:hints_body'] = 'Les conseils sur votre brouillon pour « {$a} » sont là. Ils peuvent être faux, et de bons conseils ne signifient pas une bonne note.';
$string['message:nohints'] = 'Aucun conseil sur votre brouillon pour « {$a} »';
$string['message:nohints_body'] = 'Les conseils sur votre brouillon pour « {$a} » n\'ont pas fonctionné cette fois. L\'essai ne compte pas, vous pouvez donc redemander.';
$string['message:subject'] = 'Les brouillons de feedback pour « {$a} » sont terminés';
$string['messageprovider:draftsfinished'] = 'Les brouillons de feedback sont terminés';
$string['messageprovider:hintsready'] = 'Les conseils sur votre brouillon sont là';
$string['notes:about'] = 'Écrivez en quelques mots ce qui est bien et ce qui manque. L\'IA en fait des phrases. Elle ne lit pas le travail et ne le juge pas.';
$string['notes:check'] = 'À regarder de près : cela dit peut-être autre chose que votre note';
$string['notes:compare'] = 'Comparez chaque phrase avec votre note. L\'IA peut ajouter ou déformer quelque chose, et toutes les erreurs ne sont pas signalées. Modifiez une phrase, ou videz-la pour ne pas la reprendre.';
$string['notes:done'] = 'Les phrases sont ci-dessous. Rien n\'est encore enregistré.';
$string['notes:empty'] = 'Il n\'y a aucune phrase à mettre dans le formulaire.';
$string['notes:for'] = 'Les notes concernent';
$string['notes:label'] = 'Vos notes';
$string['notes:missing'] = 'Rien n\'a été écrit pour ces notes :';
$string['notes:note'] = 'Votre note :';
$string['notes:title'] = 'Transformer vos notes en feedback';
$string['notes:use'] = 'Mettre dans le formulaire';
$string['notes:used'] = 'Votre texte pour « {$a} » est dans le formulaire. Relisez-le, puis enregistrez.';
$string['notes:working'] = 'Rédaction des phrases…';
$string['notes:write'] = 'Rédiger des phrases';
$string['overall'] = 'Feedback global';
$string['overview'] = 'Brouillons de feedback';
$string['overview:about'] = 'Les brouillons sont préparés en arrière-plan, une remise après l\'autre. Vous les trouvez à côté de chaque travail quand vous le notez. Les étudiants ne voient rien tant que vous n\'avez pas vérifié un brouillon et ne l\'avez pas enregistré comme votre feedback.';
$string['overview:added'] = 'Remises ajoutées à la liste : {$a}. Vous recevrez un message quand leurs brouillons seront terminés.';
$string['overview:all'] = 'Préparer des brouillons pour toutes les remises non notées';
$string['overview:back'] = 'Aller aux remises';
$string['overview:cancel'] = 'Annuler ce qui attend';
$string['overview:cancelled'] = 'La liste est maintenant vide. Les brouillons terminés sont toujours là.';
$string['overview:connections'] = 'Ouvrir la page Connexions';
$string['overview:failed'] = 'Remises sans brouillon après une erreur : {$a}';
$string['overview:nothing'] = 'Il n\'y avait rien à ajouter. Les remises ont déjà des brouillons, sont en attente ou n\'ont pas été remises.';
$string['overview:ready'] = 'Remises avec brouillons : {$a}';
$string['overview:waiting'] = 'Remises en attente : {$a}';
$string['panel:about'] = 'Des propositions pour vous. Les étudiants ne voient que ce que vous reprenez et enregistrez.';
$string['panel:done'] = 'Le brouillon est prêt. Le feedback et les points proposés peuvent être faux, même quand ils semblent sûrs d\'eux. Lisez le travail et décidez vous-même.';
$string['panel:draftall'] = 'Préparer un brouillon de feedback';
$string['panel:draftallagain'] = 'Refaire tout le brouillon';
$string['panel:failed'] = 'Le brouillon en arrière-plan n\'a pas fonctionné : {$a}';
$string['panel:hints'] = 'Conseils utilisés avant la remise : {$a}';
$string['panel:log'] = 'Ce que dit l\'étudiant sur son usage de l\'IA';
$string['panel:nolog'] = 'Aucune entrée.';
$string['panel:waiting'] = 'Cette remise attend un brouillon en arrière-plan.';
$string['panel:working'] = 'Lecture du travail et rédaction : {$a->number} sur {$a->total}…';
$string['pluginname'] = 'Brouillons de feedback Private AI';
$string['privacy:metadata:drafts'] = 'Le feedback préparé pour les correcteurs. Il est supprimé après 180 jours.';
$string['privacy:metadata:drafts:approvedby'] = 'Le correcteur qui a utilisé le brouillon';
$string['privacy:metadata:drafts:draft'] = 'Le brouillon de feedback';
$string['privacy:metadata:drafts:draftedby'] = 'Le correcteur qui a demandé le brouillon';
$string['privacy:metadata:drafts:evidence'] = 'Les mots de la remise auxquels le brouillon se réfère';
$string['privacy:metadata:drafts:status'] = 'Si un correcteur a utilisé le brouillon';
$string['privacy:metadata:drafts:suggestedlevel'] = 'Le niveau proposé de la grille d\'évaluation';
$string['privacy:metadata:drafts:suggestedscore'] = 'Les points proposés dans le guide d\'évaluation';
$string['privacy:metadata:drafts:timeapproved'] = 'La date d\'utilisation du brouillon';
$string['privacy:metadata:drafts:timemodified'] = 'La date de préparation du brouillon';
$string['privacy:metadata:hints'] = 'Les conseils que les étudiants ont demandés sur un brouillon';
$string['privacy:metadata:hints:content'] = 'Les conseils, avec de courts passages du brouillon';
$string['privacy:metadata:hints:marks'] = 'Les conseils que la personne veut suivre, a traités ou a écartés. Les enseignants ne voient pas cela.';
$string['privacy:metadata:hints:shared'] = 'Si les enseignants peuvent lire les conseils';
$string['privacy:metadata:hints:timecreated'] = 'La date de la demande de l\'étudiant';
$string['privacy:metadata:hub'] = 'Les remises sont envoyées, par Private AI, au Private AI Engine et aux serveurs IA du site, sans le nom de l\'étudiant.';
$string['privacy:metadata:learner'] = 'L\'étudiant';
$string['privacy:metadata:log'] = 'Ce que les étudiants disent de leur usage de l\'IA pour un devoir.';
$string['privacy:metadata:log:note'] = 'Ce qu\'ils en ont fait';
$string['privacy:metadata:log:purpose'] = 'Ce à quoi cela a servi';
$string['privacy:metadata:log:timecreated'] = 'La date d\'ajout de l\'entrée';
$string['privacy:metadata:log:tool'] = 'L\'outil utilisé';
$string['privacy:metadata:message'] = 'Les correcteurs reçoivent un message quand leurs brouillons sont terminés.';
$string['privacy:metadata:reqs'] = 'Les remises qui attendent un brouillon en arrière-plan.';
$string['privacy:metadata:reqs:requestedby'] = 'Le correcteur qui a demandé le brouillon';
$string['privacy:metadata:reqs:status'] = 'Si la remise est en attente ou si le brouillon a échoué';
$string['privacy:metadata:reqs:timecreated'] = 'La date de la demande du correcteur';
$string['privacy:you'] = 'Vous';
$string['privateai:draft'] = 'Faire préparer des brouillons de feedback et de formulaires d\'évaluation';
$string['purpose:code'] = 'Écrire ou vérifier du code';
$string['purpose:explain'] = 'Comprendre quelque chose';
$string['purpose:feedback'] = 'Un retour sur mon brouillon';
$string['purpose:ideas'] = 'Trouver des idées';
$string['purpose:language'] = 'Orthographe, grammaire ou traduction';
$string['purpose:other'] = 'Autre chose';
$string['purpose:sources'] = 'Trouver des sources';
$string['purpose:text'] = 'Rédiger des parties du texte';
$string['suggestion:level'] = '{$a->text} ({$a->points} points)';
$string['suggestion:points'] = '{$a->points} sur {$a->max} points';
$string['task:cleanup'] = 'Supprimer les anciens brouillons de feedback';
$string['task:draftsubmission'] = 'Préparer un brouillon de feedback pour une remise';
$string['task:givehints'] = 'Rédiger des conseils sur un brouillon';
$string['transparency'] = 'Demander aux étudiants comment ils ont utilisé l\'IA';
$string['transparency_help'] = 'Les étudiants peuvent indiquer où l\'IA les a aidés, jusqu\'à la fermeture des remises. Vous voyez la liste quand vous notez. C\'est ce que les étudiants disent eux-mêmes, pas un contrôle.';
