<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Contracts;

use Plugins\SchoolAiPlanner\Application\Records\CatalogueSubject;

/**
 * The narrow read this plugin needs from the school's teaching catalogue:
 * a teacher's level, the classes they are recorded as teaching, and the
 * subjects of a class.
 *
 * WHY A NARROW PORT, NOT A PUBLISHED CONTRACT. No published contract in the
 * workspace answers these questions. `school.curriculum` publishes national
 * books and teacher plans, not a subject catalogue (see docs/PORT.md). Legacy
 * source: teachers.teacher_level, class_access (teacher_id is a JSON array or a
 * bare scalar), subject_subsubjects and subjects.
 *
 * FAILS CLOSED. The default binding ({@see UnwiredTeachingCatalogue}) refuses
 * every call, so a deployment that forgets to wire it cannot prepare a fiche
 * for a class nobody checked. The project supplies the adapter.
 */
interface TeachingCatalogue
{
    /**
     * The teacher's recorded level, '' when none is recorded, or null when no
     * teacher with that identifier exists.
     */
    public function teacherLevel(string $teacherId): ?string;

    /** Is this teacher recorded as teaching this class label? */
    public function mayTeachClass(string $teacherId, string $classLabel): bool;

    /**
     * One subject of a class. $teacherId non-null pins the lookup to the
     * teacher's own assignments; null is the class-wide lookup. Either way the
     * subject must belong to THIS class.
     */
    public function subject(int $subjectId, string $classLabel, ?string $teacherId): ?CatalogueSubject;

    /**
     * Every subject of a class (the teacher's own when $teacherId is non-null,
     * otherwise the whole class). Ordered by group then subject.
     *
     * @return list<CatalogueSubject>
     */
    public function subjectsOfClass(string $classLabel, ?string $teacherId): array;
}
