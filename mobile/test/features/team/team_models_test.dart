import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/team/domain/team.dart';

void main() {
  group('TeamMember', () {
    test('parses the membership response', () {
      final member = TeamMember.fromJson({
        'user_id': 14,
        'name': 'Ada Okafor',
        'email': 'ada@example.com',
        'status': 'active',
        'joined_at': '2026-12-20T10:00:00Z',
        'role_id': 3,
        'role_name': 'Manager',
        'role_slug': 'manager',
      });

      expect(member.userId, 14);
      expect(member.roleName, 'Manager');
      expect(member.status, 'active');
      expect(member.joinedAt, isNotNull);
    });

    test('rejects incomplete membership data', () {
      expect(() => TeamMember.fromJson({'user_id': 14}), throwsFormatException);
    });
  });

  group('TeamInvitation', () {
    test('parses invitation role and never models a token', () {
      final invitation = TeamInvitation.fromJson({
        'id': 8,
        'email': 'new@example.com',
        'status': 'pending',
        'expires_at': '2026-12-31T10:00:00Z',
        'role': {'id': 2, 'name': 'Cashier', 'slug': 'cashier'},
        'inviter': {'id': 1, 'name': 'Owner', 'email': 'owner@example.com'},
      });

      expect(invitation.id, 8);
      expect(invitation.roleName, 'Cashier');
      expect(invitation.inviterName, 'Owner');
    });
  });

  group('TeamRole', () {
    test('identifies protected system and default roles', () {
      final role = TeamRole.fromJson({
        'id': 1,
        'name': 'Owner',
        'slug': 'owner',
        'is_system': true,
        'is_default': true,
        'permissions': [
          {
            'id': 1,
            'code': 'staff.view',
            'name': 'View staff',
            'module': 'staff',
          },
        ],
      });

      expect(role.isEditable, isFalse);
      expect(role.permissions.single.code, 'staff.view');
    });

    test('allows custom roles to be managed', () {
      final role = TeamRole.fromJson({
        'id': 7,
        'name': 'Stock Supervisor',
        'slug': 'stock-supervisor',
        'is_system': false,
        'is_default': false,
        'permissions': [],
      });

      expect(role.isEditable, isTrue);
      expect(role.permissions, isEmpty);
    });
  });

  test('parses paginated responses', () {
    final page = TeamPage<TeamMember>.fromJson({
      'data': [
        {
          'user_id': 14,
          'name': 'Ada Okafor',
          'email': 'ada@example.com',
          'status': 'active',
          'role_id': 3,
          'role_name': 'Manager',
          'role_slug': 'manager',
        },
      ],
      'meta': {'current_page': 1, 'last_page': 3, 'total': 51},
    }, TeamMember.fromJson);

    expect(page.items, hasLength(1));
    expect(page.currentPage, 1);
    expect(page.lastPage, 3);
    expect(page.total, 51);
  });
}
