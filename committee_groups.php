<?php if ($showCommitteeFilters): ?>
  <div class="committee-controls">
    <div class="committee-control-field">
      <label for="committee-filter">Sub-committee</label>
      <select id="committee-filter">
        <option value="all">All Sub-Committees</option>
        <?php foreach ($committeeGroups as $group): ?>
          <option value="<?= $group['id'] ?>"><?= $group['number'] ?>. <?= escapeCommitteeHtml($group['title_en']) ?> (<?= escapeCommitteeHtml($group['title_ne']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="committee-control-field committee-search-field">
      <label for="committee-search">Search members</label>
      <input id="committee-search" type="search" placeholder="Search by member name" autocomplete="off">
    </div>
  </div>
  <p id="committee-results" class="committee-results" aria-live="polite"></p>
<?php endif; ?>

<?php if ($committeeGroups === []): ?>
  <p class="committee-message">Committee groups have not been added yet.</p>
<?php else: ?>
  <div class="committee-groups" id="committee-groups">
    <?php foreach ($committeeGroups as $group): ?>
      <section class="committee-group" id="committee-<?= $group['id'] ?>" data-committee-id="<?= $group['id'] ?>" aria-labelledby="committee-title-<?= $group['id'] ?>">
        <h3 class="committee-group-title" id="committee-title-<?= $group['id'] ?>"><?= $group['number'] ?>. <?= escapeCommitteeHtml($group['title_en']) ?> <span>(<?= escapeCommitteeHtml($group['title_ne']) ?>)</span></h3>
        <?php if ($group['members'] === []): ?>
          <p class="committee-message">No members are listed in this sub-committee yet.</p>
        <?php else: ?>
          <ul class="team-grid committee-members">
            <?php foreach ($group['members'] as $member): ?>
              <?php
                $roleLabels = [
                    'coordinator' => 'संयोजक',
                    'member' => 'Committee Member · सदस्य',
                    'student_member' => 'Student Committee Member · विद्यार्थी सदस्य',
                ];
                $photoPath = is_string($member['photo_path']) ? $member['photo_path'] : '';
                $hasPhoto = preg_match('~\Auploads/committee/[a-f0-9]{32}\.(?:jpg|png|webp)\z~', $photoPath) === 1;
              ?>
              <li class="team-card<?= $member['role'] === 'coordinator' ? ' coordinator-card' : '' ?>" data-member-name="<?= escapeCommitteeHtml($member['full_name']) ?>">
                <span class="team-initials<?= $hasPhoto ? ' has-photo' : '' ?>" aria-hidden="true">
                  <?php if ($hasPhoto): ?>
                    <img src="<?= escapeCommitteeHtml($photoPath) ?>" alt="" loading="lazy">
                  <?php else: ?>
                    <?= escapeCommitteeHtml(committeeMemberInitials($member['full_name'])) ?>
                  <?php endif; ?>
                </span>
                <div class="team-member-copy">
                  <div class="team-member-name-row">
                    <h4><?= escapeCommitteeHtml($member['full_name']) ?></h4>
                    <?php if ($member['role'] === 'coordinator'): ?>
                      <span class="coordinator-badge">Coordinator</span>
                    <?php endif; ?>
                  </div>
                  <p><?= escapeCommitteeHtml($roleLabels[$member['role']] ?? 'सदस्य') ?></p>
                  <?php if ($member['is_tba']): ?>
                    <span class="committee-tba">TBA</span>
                  <?php endif; ?>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
  </div>
  <?php if ($showCommitteeFilters): ?>
    <p id="committee-no-results" class="committee-message" hidden>No members match your search.</p>
  <?php endif; ?>
<?php endif; ?>
