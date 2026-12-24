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
 * French language strings for local_aitranslate.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['aitranslate:manage'] = 'Traduire les documents du cours et montrer les traductions aux étudiants';
$string['approved'] = 'Les étudiants peuvent maintenant lire cette traduction.';
$string['client:about'] = 'Traduit les pages, les livres et les descriptions de devoirs. Un enseignant vérifie chaque traduction avant que les étudiants la voient.';
$string['deleted'] = 'La traduction est supprimée.';
$string['edit'] = 'Vérifier la traduction';
$string['edit:approve'] = 'Montrer aux étudiants';
$string['edit:back'] = 'Tous les textes';
$string['edit:compared'] = 'J\'ai comparé la traduction avec l\'original.';
$string['edit:delete'] = 'Supprimer cette traduction';
$string['edit:doubtful'] = 'Passages à regarder en premier : {$a}.';
$string['edit:marks'] = 'Des marques comme &lt;1&gt;mots&lt;/1&gt; représentent des liens ou des mots en gras, et &lt;2/&gt; une formule, une image ou du code. Conservez chacune d\'elles une seule fois et placez-les au bon endroit.';
$string['edit:new'] = 'Nouveau ou modifié. Les étudiants voient l\'original.';
$string['edit:notshown'] = 'Les étudiants ne voient pas cette traduction.';
$string['edit:open'] = 'Passages sans traduction : {$a}. Les étudiants les voient dans la langue d\'origine.';
$string['edit:passage'] = 'Traduction du passage {$a}';
$string['edit:preview'] = 'Aperçu';
$string['edit:save'] = 'Enregistrer le brouillon';
$string['edit:shown'] = 'Les étudiants peuvent lire cette traduction.';
$string['edit:translate'] = 'Enregistrer et traduire ce qui manque';
$string['edit:unseen'] = 'Les étudiants voient encore la version précédente tant que vous n\'avez pas choisi « Montrer aux étudiants ».';
$string['edit:warning'] = 'Les traductions par IA peuvent sembler justes et dire pourtant autre chose. Regardez de près les consignes, les dates, les négations et les termes techniques. Si vous ne parlez pas la langue, demandez à quelqu\'un qui la parle avant de la montrer aux étudiants.';
$string['edit:withdraw'] = 'Cacher aux étudiants';
$string['error:compare'] = 'Vos modifications sont enregistrées. Pour montrer la traduction aux étudiants, confirmez que vous l\'avez comparée avec l\'original.';
$string['error:gone'] = 'Cette traduction n\'est pas disponible.';
$string['event:shown'] = 'Traduction montrée aux étudiants';
$string['event:withdrawn'] = 'Traduction cachée aux étudiants';
$string['index:about'] = 'L\'IA traduit, vous vérifiez. Les étudiants ne voient une traduction qu\'après votre accord, et peuvent toujours revenir à l\'original. Les questions des tests sont exclues, car une petite erreur peut changer la bonne réponse.';
$string['index:ask'] = 'Traduire les textes choisis';
$string['index:check'] = 'Vérifier';
$string['index:none'] = 'Il n\'y a aucune page, aucun livre ni aucun devoir dans ce cours.';
$string['index:original'] = 'Original';
$string['index:show'] = 'Lister les textes';
$string['index:solve'] = 'Résoudre ce problème';
$string['index:unchecked'] = 'Aucune personne parlant {$a} n\'a vérifié la qualité de l\'écriture des modèles. Les petits modèles font plus d\'erreurs dans les langues autres que l\'anglais. Lisez tout avant de le montrer aux étudiants.';
$string['language'] = 'Traduire en';
$string['message:finished'] = 'Les traductions en {$a->language} sont prêtes';
$string['message:finished_body'] = 'Les traductions en {$a->language} pour « {$a->course} » sont prêtes. Veuillez les vérifier. Les étudiants ne les voient pas encore.';
$string['messageprovider:finished'] = 'Des traductions sont prêtes à être vérifiées';
$string['notes'] = 'Souhaits pour la traduction';
$string['notes:help'] = 'Par exemple comment s\'adresser aux étudiants, ou comment traduire un terme. Laissez vide si vous n\'en avez pas.';
$string['nothingqueued'] = 'Il n\'y avait rien à traduire.';
$string['off'] = 'Private AI n\'est pas disponible pour les enseignants ici.';
$string['offer'] = 'Ce texte est aussi disponible dans d\'autres langues, traduit avec l\'IA et vérifié par un enseignant :';
$string['pluginname'] = 'Private AI traduction de cours';
$string['privacy:item'] = 'Traductions des documents du cours';
$string['privacy:item:approvedby'] = 'Enseignant qui l\'a montrée aux étudiants';
$string['privacy:item:timeapproved'] = 'Quand elle a été montrée aux étudiants';
$string['privacy:item:timecreated'] = 'Quand elle a été demandée';
$string['privacy:item:userid'] = 'Enseignant qui l\'a demandée';
$string['problem:figures'] = 'Un nombre est différent ou manque.';
$string['problem:length'] = 'Beaucoup plus court ou plus long que l\'original.';
$string['problem:marks'] = 'Une marque manque ou figure deux fois, un lien, une formule ou une image n\'est donc pas à sa place.';
$string['problem:missing'] = 'Le modèle n\'a donné aucune traduction.';
$string['problem:mixed'] = 'Plusieurs alphabets sont mélangés.';
$string['problem:same'] = 'Non traduit.';
$string['problem:terms'] = 'Un terme du glossaire du cours a été traduit, Moodle ne crée donc pas de lien vers lui.';
$string['problem:toolong'] = 'Trop long pour une seule requête. Divisez le paragraphe dans l\'original, ou traduisez-le vous-même.';
$string['queued'] = 'Textes à traduire : {$a}. Cela se fait en arrière-plan. Vous recevrez un message.';
$string['saved'] = 'Le brouillon est enregistré. Les étudiants ne voient pas encore vos modifications.';
$string['status:draft'] = 'Prête à être vérifiée.';
$string['status:empty'] = 'Rien à traduire.';
$string['status:failed'] = 'Cela n\'a pas fonctionné : {$a}';
$string['status:multilang'] = 'Contient déjà plusieurs langues pour le filtre multi-langue. Ajoutez la traduction à cet endroit.';
$string['status:none'] = 'Non traduit.';
$string['status:open'] = 'Passages sans traduction : {$a}.';
$string['status:queued'] = 'En attente de traduction.';
$string['status:shown'] = 'Les étudiants peuvent la lire.';
$string['task:translate'] = 'Traduire les documents du cours';
$string['translations'] = 'Traductions';
$string['view:draft'] = 'Ceci est un brouillon. Les étudiants ne le voient pas ainsi.';
$string['view:mixed'] = 'Les passages marqués d\'un trait sur le côté sont affichés dans la langue d\'origine, car leur traduction n\'a pas encore été vérifiée.';
$string['view:next'] = 'Chapitre suivant';
$string['view:note'] = 'Traduit avec l\'IA et vérifié par un enseignant. En cas de doute, l\'original fait foi.';
$string['view:original'] = 'Afficher l\'original';
$string['view:previous'] = 'Chapitre précédent';
$string['withdrawn'] = 'Les étudiants ne voient plus cette traduction. Le brouillon est toujours là.';
