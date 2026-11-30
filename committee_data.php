<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function escapeCommitteeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function committeeMemberInitials(string $name): string
{
    $words = preg_split('/\s+/u', trim($name));
    if ($words === false || $words === []) {
        return '?';
    }

    $initials = '';
    foreach ([$words[0], $words[count($words) - 1]] as $word) {
        if ($word !== '') {
            $initials .= strtoupper(substr($word, 0, 1));
        }
    }

    return $initials !== '' ? $initials : '?';
}

function loadCommitteeGroups(?int $committeeNumber = null): array
{
    if ($committeeNumber !== null && $committeeNumber < 1) {
        throw new InvalidArgumentException('Committee number must be positive.');
    }

    $committeeFilter = $committeeNumber === null
        ? ''
        : 'WHERE s.committee_no = ' . $committeeNumber;
    $connection = alumniDatabase();

    try {
        $result = $connection->query(
            "SELECT s.id AS sub_committee_id, s.committee_no, s.title_en, s.title_ne,
                    m.id AS member_id, m.full_name, m.member_role, m.photo_path, m.is_tba
             FROM sub_committees AS s
             LEFT JOIN committee_members AS m ON m.sub_committee_id = s.id
             {$committeeFilter}
             ORDER BY s.committee_no,
                      CASE m.member_role
                          WHEN 'coordinator' THEN 0
                          WHEN 'member' THEN 1
                          ELSE 2
                      END,
                      m.id"
        );

        $committeeGroups = [];
        while ($row = $result->fetch_assoc()) {
            $groupId = (int) $row['sub_committee_id'];
            if (!isset($committeeGroups[$groupId])) {
                $committeeGroups[$groupId] = [
                    'id' => $groupId,
                    'number' => (int) $row['committee_no'],
                    'title_en' => $row['title_en'],
                    'title_ne' => $row['title_ne'],
                    'members' => [],
                ];
            }

            if ($row['member_id'] !== null) {
                $committeeGroups[$groupId]['members'][] = [
                    'id' => (int) $row['member_id'],
                    'full_name' => $row['full_name'],
                    'role' => $row['member_role'],
                    'photo_path' => $row['photo_path'],
                    'is_tba' => (bool) $row['is_tba'],
                ];
            }
        }

        return array_values($committeeGroups);
    } finally {
        $connection->close();
    }
}
