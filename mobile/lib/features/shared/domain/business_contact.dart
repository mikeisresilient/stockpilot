enum BusinessContactType { customer, supplier }

extension BusinessContactTypeX on BusinessContactType {
  String get endpoint =>
      this == BusinessContactType.customer ? 'customers' : 'suppliers';
  String get singular =>
      this == BusinessContactType.customer ? 'customer' : 'supplier';
  String get plural =>
      this == BusinessContactType.customer ? 'customers' : 'suppliers';
  String get title =>
      this == BusinessContactType.customer ? 'Customers' : 'Suppliers';
  String get subtitle => this == BusinessContactType.customer
      ? 'Keep customer profiles and contact details organised.'
      : 'Manage supplier records, contacts and purchasing relationships.';
  String get viewPermission => '$endpoint.view';
  String get createPermission => '$endpoint.create';
  String get updatePermission => '$endpoint.update';
  String get archivePermission => '$endpoint.archive';
}

class BusinessContact {
  const BusinessContact({
    required this.id,
    required this.name,
    required this.status,
    this.phone,
    this.email,
    this.address,
    this.notes,
    this.contactPerson,
    this.taxId,
    this.creatorName,
  });

  final int id;
  final String name;
  final String status;
  final String? phone;
  final String? email;
  final String? address;
  final String? notes;
  final String? contactPerson;
  final String? taxId;
  final String? creatorName;

  factory BusinessContact.fromJson(Map<String, dynamic> json) {
    final id = _readInt(json['id']);
    final name = json['name'];
    if (id == null || name is! String) {
      throw const FormatException('Invalid customer or supplier response.');
    }
    final creator = _asMapOrNull(json['creator']);
    return BusinessContact(
      id: id,
      name: name,
      status: json['status']?.toString() ?? 'active',
      phone: _optionalString(json['phone']),
      email: _optionalString(json['email']),
      address: _optionalString(json['address']),
      notes: _optionalString(json['notes']),
      contactPerson: _optionalString(json['contact_person']),
      taxId: _optionalString(json['tax_id']),
      creatorName: _optionalString(creator?['name']),
    );
  }
}

class BusinessContactsPage {
  const BusinessContactsPage({
    required this.items,
    required this.total,
    required this.currentPage,
    required this.lastPage,
  });

  final List<BusinessContact> items;
  final int total;
  final int currentPage;
  final int lastPage;

  factory BusinessContactsPage.fromJson(Map<String, dynamic> json) {
    final rawItems = json['data'];
    if (rawItems is! List) {
      throw const FormatException(
        'Invalid customer or supplier list response.',
      );
    }
    final meta = _asMapOrNull(json['meta']) ?? const <String, dynamic>{};
    return BusinessContactsPage(
      items: rawItems
          .map((item) => BusinessContact.fromJson(_asMap(item)))
          .toList(growable: false),
      total: _readInt(meta['total']) ?? rawItems.length,
      currentPage: _readInt(meta['current_page']) ?? 1,
      lastPage: _readInt(meta['last_page']) ?? 1,
    );
  }
}

class BusinessContactsQuery {
  const BusinessContactsQuery({
    required this.businessId,
    required this.type,
    this.search = '',
    this.status,
    this.page = 1,
  });

  final int businessId;
  final BusinessContactType type;
  final String search;
  final String? status;
  final int page;

  @override
  bool operator ==(Object other) =>
      other is BusinessContactsQuery &&
      other.businessId == businessId &&
      other.type == type &&
      other.search == search &&
      other.status == status &&
      other.page == page;

  @override
  int get hashCode => Object.hash(businessId, type, search, status, page);
}

Map<String, dynamic> _asMap(Object? value) {
  if (value is Map<String, dynamic>) return value;
  if (value is Map) {
    return value.map((key, item) => MapEntry(key.toString(), item));
  }
  throw const FormatException('Invalid contact item in API response.');
}

Map<String, dynamic>? _asMapOrNull(Object? value) =>
    value == null ? null : _asMap(value);

int? _readInt(Object? value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  if (value is String) return int.tryParse(value);
  return null;
}

String? _optionalString(Object? value) {
  if (value == null) return null;
  final text = value.toString().trim();
  return text.isEmpty ? null : text;
}
