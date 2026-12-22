import type { Graph } from './graph';

/** One parameter of a node type, as described by node_catalogue::describe(). */
export interface ParamInfo {
  name: string;
  kind: 'text' | 'textarea' | 'number' | 'select' | 'event' | 'user' | 'function' | 'json';
  required: boolean;
  options: string[];
  label: string;
  optionlabels: Record<string, string>;
}

/** One entry of the node palette. */
export interface NodeTypeInfo {
  type: string;
  label: string;
  description: string;
  category: string;
  branches: string[];
  params: ParamInfo[];
}

export interface EditorData {
  id: number;
  name: string;
  enabled: boolean;
  graph: Graph;
  nodetypes: NodeTypeInfo[];
  events: string[];
  functions: string[];
  strings: Record<string, string>;
  /** Names of the ids in the graph, keyed "field:value", such as "courseid:7". */
  names: Record<string, string>;
  /** Who the workflow runs as, and whether the current user may pick someone else. */
  runasuserid: number;
  runasname: string;
  canchooserunas: boolean;
}

export interface SaveRequest {
  id: number;
  name: string;
  enabled: boolean;
  graph: Graph;
  /** 0 for the person saving. */
  runasuserid: number;
}

export interface SaveProblem {
  code: string;
  message: string;
  nodeids: string[];
}

export interface SaveResult {
  id: number;
  enabled: boolean;
  errors: SaveProblem[];
  runasuserid?: number;
  runasname?: string;
}

/** A user found by the run-as search. */
export interface FoundUser {
  id: number;
  fullname: string;
  /** Identity fields the viewer may see, such as the email address. */
  identity: string;
}

export interface UserSearchResult {
  users: FoundUser[];
  /** More users matched than were returned. */
  overflow: boolean;
}

export type UserSearch = (query: string) => Promise<UserSearchResult>;

/** The user a workflow runs as. */
export interface RunAs {
  id: number;
  name: string;
}

/** What the editor needs from the server. Tests pass a fake. */
export interface Client {
  load(workflowid: number): Promise<EditorData>;
  save(request: SaveRequest): Promise<SaveResult>;
  run(workflowid: number): Promise<boolean>;
  searchUsers: UserSearch;
}
