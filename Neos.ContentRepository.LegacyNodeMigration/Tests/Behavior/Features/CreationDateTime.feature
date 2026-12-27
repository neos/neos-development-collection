Feature: Keep the creation date of the legacy nodes

  The "creationdatetime" of each node data row is exported as "initiatingTimestamp" event metadata,
  so the imported nodes keep it as "originalCreated" instead of getting the time of the import.

  Background:
    Given using the following content dimensions:
      | Identifier | Default | Values     | Generalizations |
      | language   | en      | en, de, ch | ch->de          |
    And using the following node types:
    """yaml
    'Neos.Neos:Site': {}
    'Some.Package:Homepage':
      superTypes:
        'Neos.Neos:Site': true
      properties:
        'text':
          type: string
    """
    And using identifier "default", I define a content repository
    And I am in content repository "default"

  Scenario: The creation date of each row is exported as initiating timestamp
    When I have the following node data rows:
      | Identifier    | Path             | Node Type             | Dimension Values     | Properties      | Creation DateTime         |
      | sites-node-id | /sites           | unstructured          |                      |                 | 2015-02-01 08:00:00+00:00 |
      | site-node-id  | /sites/test-site | Some.Package:Homepage | {"language": ["de"]} | {"text": "foo"} | 2015-03-01 10:00:00+01:00 |
      | site-node-id  | /sites/test-site | Some.Package:Homepage | {"language": ["ch"]} | {"text": "bar"} | 2016-07-01 12:30:00+02:00 |
    And I run the event migration
    Then I expect the following events to be exported
      | Type                                | Payload                                                                                       | Metadata                                             |
      | RootNodeAggregateWithNodeWasCreated | {"nodeAggregateId": "sites-node-id"}                                                          | {"initiatingTimestamp": "2015-02-01T08:00:00+00:00"} |
      | NodeAggregateWithNodeWasCreated     | {"nodeAggregateId": "site-node-id", "originDimensionSpacePoint": {"language": "de"}}          | {"initiatingTimestamp": "2015-03-01T09:00:00+00:00"} |
      | NodeSpecializationVariantWasCreated | {"nodeAggregateId": "site-node-id", "specializationOrigin": {"language": "ch"}}               | {"initiatingTimestamp": "2016-07-01T10:30:00+00:00"} |
      | NodePropertiesWereSet               | {"nodeAggregateId": "site-node-id", "originDimensionSpacePoint": {"language": "ch"}}          | {"initiatingTimestamp": "2016-07-01T10:30:00+00:00"} |

  Scenario: Rows without creation date are exported without metadata
    When I have the following node data rows:
      | Identifier    | Path             | Node Type             | Dimension Values     |
      | sites-node-id | /sites           | unstructured          |                      |
      | site-node-id  | /sites/test-site | Some.Package:Homepage | {"language": ["de"]} |
    And I run the event migration
    Then I expect the following events to be exported
      | Type                                | Payload                              | Metadata |
      | RootNodeAggregateWithNodeWasCreated | {"nodeAggregateId": "sites-node-id"} |          |
      | NodeAggregateWithNodeWasCreated     | {"nodeAggregateId": "site-node-id"}  |          |

  Scenario: The imported nodes keep the creation date as originalCreated
    When I have the following node data rows:
      | Identifier    | Path             | Node Type             | Dimension Values     | Creation DateTime         |
      | sites-node-id | /sites           | unstructured          |                      | 2015-02-01 08:00:00+00:00 |
      | site-node-id  | /sites/test-site | Some.Package:Homepage | {"language": ["de"]} | 2015-03-01 10:00:00+01:00 |
      | site-node-id  | /sites/test-site | Some.Package:Homepage | {"language": ["ch"]} | 2016-07-01 12:30:00+02:00 |
    And I run the event migration
    And the command CreateRootWorkspace is executed with payload:
      | Key                | Value     |
      | workspaceName      | "live"    |
      | newContentStreamId | "cs-live" |
    And I am in workspace "live"
    And the current date and time is "2024-01-01T12:00:00+00:00"
    And I import the events.jsonl
    And the imported events are caught up
    When I am in workspace "live" and dimension space point {"language": "de"}
    Then I expect the node "site-node-id" to have the following timestamps:
      | created             | originalCreated     | lastModified | originalLastModified |
      | 2024-01-01 12:00:00 | 2015-03-01 09:00:00 |              |                      |
    When I am in workspace "live" and dimension space point {"language": "ch"}
    Then I expect the node "site-node-id" to have the following timestamps:
      | created             | originalCreated     | lastModified | originalLastModified |
      | 2024-01-01 12:00:00 | 2016-07-01 10:30:00 |              |                      |
