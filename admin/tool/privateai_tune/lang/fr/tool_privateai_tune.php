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
 * French texts.
 *
 * @package    tool_privateai_tune
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['answer'] = 'Réponse que le modèle doit donner';
$string['answer_help'] = 'Écrivez comme vous répondriez à une personne inscrite : de façon complète, juste et dans le ton souhaité. Le modèle reprend le style autant que le contenu.';
$string['base'] = 'Modèle de départ';
$string['base_help'] = 'Modèles dans le dossier du Private AI Engine. Un petit modèle, jusqu\'à environ 4 milliards de paramètres, demande moins de mémoire et apprend tout aussi bien un style.';
$string['change:open'] = 'Changer le modèle du site';
$string['checked'] = 'J\'ai lu les deux textes. Ils ne contiennent ni nom ni autre détail sur une personne, et tout le monde sur ce site peut les lire.';
$string['compare'] = 'Comparer avant de l\'utiliser';
$string['compare:about'] = 'Personne n\'utilise encore le nouveau modèle. Posez vos questions de test aux deux modèles et lisez les réponses côte à côte. Un modèle entraîné peut devenir moins bon pour ce qui ne figurait pas dans les exemples.';
$string['compare:open'] = 'Comparer les modèles';
$string['confirm:delete'] = 'Supprimer l\'entraînement « {$a} » ? Le modèle est aussi supprimé sur le moteur. Une copie sur votre serveur d\'IA y reste jusqu\'à ce que vous la supprimiez, par exemple avec « ollama rm ». Cette action est définitive.';
$string['confirm:licence'] = 'La licence du modèle de départ autorise les versions modifiées, et j\'en respecte les conditions.';
$string['confirm:remembers'] = 'Je comprends que le modèle peut répéter les exemples à toute personne qui l\'utilise, et qu\'il ne peut pas oublier un exemple en particulier.';
$string['courseof'] = '{$a->name} ({$a->count})';
$string['courses'] = 'Exemples de ces cours';
$string['deleted'] = 'L\'entraînement « {$a} » a été supprimé.';
$string['deletedcourse'] = 'Cours supprimé';
$string['error:gone'] = 'Cette réponse n\'est plus partagée avec tout le cours, ou elle est déjà un exemple.';
$string['error:locked'] = 'Cet entraînement est en cours de modification. Réessayez dans une minute.';
$string['error:name'] = 'Utilisez de 2 à 60 lettres minuscules, chiffres, points, tirets et traits de soulignement, en commençant par une lettre ou un chiffre.';
$string['error:nameused'] = 'Un entraînement porte déjà ce nom.';
$string['error:noright'] = 'La personne qui a demandé cet entraînement n\'a plus le droit d\'entraîner des modèles. Demandez-le à nouveau.';
$string['error:personal'] = 'Ce texte contient le nom d\'une personne de ce cours, une adresse e-mail, un numéro de téléphone ou d\'identification. Retirez-le, car un modèle entraîné ne peut pas l\'oublier.';
$string['error:toofew'] = 'Il faut au moins {$a->least} exemples. {$a->found} sont utilisables.';
$string['error:toolong'] = '{$a} caractères au maximum.';
$string['error:toomany'] = 'Un cours peut avoir au maximum {$a} exemples.';
$string['error:toomuch'] = 'Un entraînement prend au maximum {$a->most} exemples, et ces cours en ont {$a->found}. Choisissez moins de cours.';
$string['event:pair_changed'] = 'Exemple d\'entraînement modifié';
$string['event:run_changed'] = 'Entraînement d\'un modèle demandé ou supprimé';
$string['examples'] = 'Exemples';
$string['examples:few'] = 'Il y a {$a->count} exemples. Un entraînement demande au moins {$a->least} questions différentes.';
$string['examples:none'] = 'Aucun exemple n\'a encore été libéré. Les enseignants trouvent la page « Exemples pour un modèle » dans le menu de leur cours.';
$string['find'] = 'Je l\'ai ajouté : chercher le modèle';
$string['found'] = 'Le modèle « {$a} » est sur votre serveur d\'IA. Comparez-le avant de l\'utiliser.';
$string['install'] = 'Le mettre sur votre serveur d\'IA';
$string['install:about'] = 'Le modèle est un dossier sur le serveur du moteur. Exécutez-y l\'une de ces commandes. Si votre serveur d\'IA est une autre machine, copiez d\'abord le dossier et adaptez le chemin. Ces étapes vous reviennent, car les fichiers pèsent plusieurs gigaoctets.';
$string['instruction'] = 'Consigne (facultative)';
$string['instruction_help'] = 'Une phrase que le modèle lit avant chaque exemple, par exemple « Tu es un tuteur bienveillant ». Laissez ce champ vide en cas de doute.';
$string['intro'] = 'Entraînez un petit modèle avec des questions et des réponses vérifiées par des enseignants. Il apprend le ton et les réponses habituelles de votre établissement. Pour les faits, le matériel de cours convient mieux : l\'assistant le lit, cite ses sources, et une modification compte aussitôt.';
$string['madefrom'] = 'À partir de {$a->base}, avec {$a->courses}. {$a->time}';
$string['name'] = 'Nom du nouveau modèle';
$string['name_help'] = 'Tel qu\'il apparaîtra sur votre serveur d\'IA, par exemple campus-tutor.';
$string['night'] = 'Le travail lourd attend la plage horaire {$a}.';
$string['nobases'] = 'Le moteur peut entraîner des modèles, mais son dossier n\'en contient aucun. Placez-en un et vérifiez à nouveau la connexion.';
$string['noengine'] = 'L\'entraînement demande un Private AI Engine avec une carte graphique, quelques bibliothèques supplémentaires et un dossier de modèles. Le guide des administrateurs l\'explique.';
$string['noengine:open'] = 'Ouvrir les connexions';
$string['notfound'] = 'Il n\'y a pas encore de modèle « {$a} » sur votre serveur d\'IA. Exécutez d\'abord la commande.';
$string['order'] = 'Entraîner un modèle';
$string['ordered'] = 'L\'entraînement est demandé. Il commence dans quelques minutes, ou dans la plage horaire du travail lourd.';
$string['pair:add'] = 'Ajouter un exemple';
$string['pairs'] = 'Exemples pour un modèle';
$string['pairs:count'] = 'Ce cours a {$a->count} exemples. Un entraînement en demande au moins {$a->least}, et ils peuvent venir de plusieurs cours.';
$string['pairs:none'] = 'Rien n\'a encore été libéré.';
$string['pairs:released'] = 'Exemples libérés';
$string['pluginname'] = 'Studio d\'entraînement';
$string['privacy:engine'] = 'Les exemples libérés sont envoyés au Private AI Engine pour un entraînement. Il les supprime à la fin. Le modèle qui les a appris reste.';
$string['privacy:pair'] = 'Questions et réponses qu\'un enseignant a libérées pour entraîner un modèle. Elles appartiennent au cours.';
$string['privacy:pair:answer'] = 'La réponse.';
$string['privacy:pair:question'] = 'La question.';
$string['privacy:pair:timemodified'] = 'Quand l\'exemple a été libéré ou modifié.';
$string['privacy:pair:usermodified'] = 'Qui l\'a libéré.';
$string['privacy:run'] = 'Entraînements de modèles.';
$string['privacy:run:instruction'] = 'Ce qui est dit au modèle avant chaque question.';
$string['privacy:run:name'] = 'Nom du modèle.';
$string['privacy:run:timecreated'] = 'Quand il a été demandé.';
$string['privacy:run:usermodified'] = 'Qui l\'a demandé.';
$string['privateai_tune:approve'] = 'Libérer des exemples d\'un cours pour entraîner un modèle';
$string['privateai_tune:manage'] = 'Entraîner des modèles avec des exemples libérés';
$string['question'] = 'Question';
$string['released'] = 'L\'exemple a été libéré.';
$string['report'] = 'Appris à partir de {$a->learned} exemples. {$a->held} autres ont été gardés pour le tester.';
$string['report:better'] = 'Il correspond mieux qu\'avant aux exemples gardés. C\'est un premier signe, pas une preuve.';
$string['report:same'] = 'Il ne correspond pas mieux qu\'avant aux exemples gardés. Ne l\'utilisez pas : ajoutez plutôt des exemples plus nombreux et plus variés.';
$string['skipped'] = 'Exemples laissés de côté à cause d\'un détail personnel : {$a}';
$string['status:done'] = 'Terminé, pas encore sur le serveur d\'IA';
$string['status:failed'] = 'Échec';
$string['status:queued'] = 'En attente du moteur';
$string['status:ready'] = 'Sur le serveur d\'IA';
$string['status:waiting'] = 'Demandé';
$string['status:working'] = 'Entraînement en cours';
$string['suggestions'] = 'Réponses que vous pourriez libérer';
$string['suggestions:about'] = 'Des enseignants ont partagé ces réponses avec tout le cours. Relisez chacune avant de la libérer.';
$string['take'] = 'Libérer';
$string['takeback'] = 'Retirer';
$string['takenback'] = 'L\'exemple a été retiré. Les modèles entraînés avec lui auparavant le connaissent toujours.';
$string['task:follow'] = 'Lancer les entraînements et suivre leur progression';
$string['warning:order'] = 'Un entraînement occupe la carte graphique de quelques minutes à plusieurs heures. Si l\'assistant tourne sur la même carte, il est lent ou ne répond pas pendant ce temps.';
$string['warning:pairs'] = 'Ce que vous libérez ici peut être appris par un modèle et répété à tout le monde sur ce site, aussi en dehors de ce cours. Le retirer plus tard ne le fait pas oublier à un modèle entraîné. Ne libérez donc ni noms, ni notes, ni questions d\'examen, ni rien que seul ce cours peut savoir.';
$string['warning:studio'] = 'Un modèle entraîné retient ses exemples pour toujours, et il peut encore se tromper. Vous êtes responsable de sa vérification avant que des personnes inscrites l\'utilisent, et de la base légale des exemples. Dans l\'UE, modifier un modèle peut entraîner des obligations de fournisseur selon l\'AI Act.';
