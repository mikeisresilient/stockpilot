import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/shared/domain/business_contact.dart';

void main() {
  group('BusinessContact', () {
    test('parses customer fields and optional creator', () {
      final contact = BusinessContact.fromJson({
        'id': 7,
        'name': 'Ada Lovelace',
        'phone': '08012345678',
        'email': 'ada@example.com',
        'address': 'Lagos',
        'notes': 'Retail customer',
        'status': 'active',
        'creator': {'name': 'Store Owner'},
      });

      expect(contact.id, 7);
      expect(contact.name, 'Ada Lovelace');
      expect(contact.phone, '08012345678');
      expect(contact.email, 'ada@example.com');
      expect(contact.address, 'Lagos');
      expect(contact.notes, 'Retail customer');
      expect(contact.creatorName, 'Store Owner');
      expect(contact.contactPerson, isNull);
    });

    test('parses supplier contact person and tax id', () {
      final contact = BusinessContact.fromJson({
        'id': '12',
        'name': 'Acme Supplies',
        'contact_person': 'Jane Doe',
        'phone': '08099998888',
        'email': 'sales@acme.example',
        'tax_id': 'TIN-123',
        'status': 'inactive',
      });

      expect(contact.id, 12);
      expect(contact.contactPerson, 'Jane Doe');
      expect(contact.taxId, 'TIN-123');
      expect(contact.status, 'inactive');
    });

    test('normalises blank optional fields to null', () {
      final contact = BusinessContact.fromJson({
        'id': 1,
        'name': 'Walk-in Customer',
        'phone': '   ',
      });
      expect(contact.phone, isNull);
      expect(contact.email, isNull);
      expect(contact.status, 'active');
    });

    test('rejects invalid contact identity', () {
      expect(
        () => BusinessContact.fromJson({'id': 'bad', 'name': 'Broken'}),
        throwsFormatException,
      );
    });
  });

  group('BusinessContactsPage', () {
    test('parses pagination metadata', () {
      final page = BusinessContactsPage.fromJson({
        'data': [
          {'id': 1, 'name': 'Customer One', 'status': 'active'},
        ],
        'meta': {'current_page': 2, 'last_page': 4, 'total': 61},
      });
      expect(page.items, hasLength(1));
      expect(page.currentPage, 2);
      expect(page.lastPage, 4);
      expect(page.total, 61);
    });

    test('handles an empty paginated result', () {
      final page = BusinessContactsPage.fromJson({
        'data': [],
        'meta': {'current_page': 1, 'last_page': 1, 'total': 0},
      });
      expect(page.items, isEmpty);
      expect(page.total, 0);
    });

    test('rejects a malformed list response', () {
      expect(
        () => BusinessContactsPage.fromJson({'data': 'not-a-list'}),
        throwsFormatException,
      );
    });
  });

  test('query equality includes type, filters and page', () {
    const first = BusinessContactsQuery(
      businessId: 1,
      type: BusinessContactType.customer,
      search: 'Ada',
      status: 'active',
      page: 2,
    );
    const same = BusinessContactsQuery(
      businessId: 1,
      type: BusinessContactType.customer,
      search: 'Ada',
      status: 'active',
      page: 2,
    );
    const otherType = BusinessContactsQuery(
      businessId: 1,
      type: BusinessContactType.supplier,
      search: 'Ada',
      status: 'active',
      page: 2,
    );
    expect(first, same);
    expect(first.hashCode, same.hashCode);
    expect(first, isNot(otherType));
  });
}
